<?php

namespace Packstub\FormBuilder\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;

/**
 * Where the file upload field keeps files: a directory per form on the
 * uploads disk, a random name per file with the original one kept after a
 * separator, so a download can carry it back.
 *
 * With a database per tenant, form ids repeat from one tenant to the next:
 * when the uploads disk is shared by the tenants, each tenant's forms go
 * under "tenants/{tenant key}" (see tenantKey()).
 */
final class Uploads
{
    public const SEPARATOR = '__';

    public const TENANTS = 'tenants';

    public static function disk(): string
    {
        return (string) config('packstub-form-builder.uploads.disk', 'local');
    }

    public static function directory(Form $form): string
    {
        return self::root().'/'.$form->getKey();
    }

    /**
     * The directory that holds the forms' directories: config
     * "uploads.directory", followed by "tenants/{key}" for a tenant whose
     * uploads would otherwise share the disk with other tenants.
     */
    public static function root(): string
    {
        $key = self::tenantKey();

        return self::configuredRoot().($key !== null ? '/'.self::TENANTS.'/'.$key : '');
    }

    /**
     * Config "uploads.directory", trimmed.
     */
    public static function configuredRoot(): string
    {
        return trim((string) config('packstub-form-builder.uploads.directory', 'form-builder'), '/');
    }

    /**
     * The tenant directory segment, or null. Config "uploads.per_tenant":
     * false never adds one; true adds one whenever a tenant of
     * stancl/tenancy (Filament Tenancy) is initialized; null (the default)
     * only when that tenant's filesystem bootstrapper leaves the uploads
     * disk shared (it is off, or the disk is not one it suffixes).
     */
    public static function tenantKey(): ?string
    {
        $setting = config('packstub-form-builder.uploads.per_tenant');

        if ($setting === false) {
            return null;
        }

        $class = 'Stancl\\Tenancy\\Tenancy';

        if (! class_exists($class) || ! app()->bound($class)) {
            return null;
        }

        $tenancy = app($class);
        $tenant = ($tenancy->initialized ?? false) ? ($tenancy->tenant ?? null) : null;

        if (! is_object($tenant) || ! method_exists($tenant, 'getTenantKey')) {
            return null;
        }

        if ($setting === null && self::diskIsPerTenant()) {
            return null;
        }

        $key = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $tenant->getTenantKey());

        return $key === '' || $key === null ? null : $key;
    }

    /**
     * Whether stancl's filesystem bootstrapper gives each tenant its own
     * root on the uploads disk.
     */
    protected static function diskIsPerTenant(): bool
    {
        return in_array('Stancl\\Tenancy\\Bootstrappers\\FilesystemTenancyBootstrapper', (array) config('tenancy.bootstrappers', []), true)
            && in_array(self::disk(), (array) config('tenancy.filesystem.disks', []), true);
    }

    /**
     * Store an uploaded file and return its path on the disk.
     */
    public static function store(UploadedFile $file, Form $form): string
    {
        $original = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file', 60, '');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $name = Str::ulid().self::SEPARATOR.$original.'.'.$extension;

        return (string) $file->storeAs(self::directory($form), $name, ['disk' => self::disk()]);
    }

    /**
     * Store a base64 data URI (the JSON API) and return its path.
     */
    public static function storeDataUri(string $dataUri, Form $form, ?string $filename = null): ?string
    {
        if (! preg_match('~^data:([\w/.+-]+);base64,(.+)$~s', $dataUri, $matches)) {
            return null;
        }

        $contents = base64_decode($matches[2], true);

        if ($contents === false) {
            return null;
        }

        $temp = tempnam(sys_get_temp_dir(), 'fb-upload');
        file_put_contents($temp, $contents);

        $extension = $filename !== null ? pathinfo($filename, PATHINFO_EXTENSION) : '';
        $file = new UploadedFile($temp, $filename ?: 'upload'.($extension !== '' ? '.'.$extension : ''), $matches[1], null, true);

        try {
            return self::store($file, $form);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * The original file name a stored path carries.
     */
    public static function originalName(string $path): string
    {
        $basename = basename($path);
        $position = strpos($basename, self::SEPARATOR);

        return $position === false ? $basename : substr($basename, $position + strlen(self::SEPARATOR));
    }

    /**
     * The stored paths a submitted value holds (a path or a list of paths).
     *
     * @return array<int, string>
     */
    public static function files(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        return array_values(array_filter(array_map(fn ($item): string => is_string($item) ? $item : '', (array) $value)));
    }

    /**
     * Whether a path is one of the form's own uploads: a file directly in
     * its directory, never a path a submitter made up to reach another
     * form's files or anything else on the disk.
     */
    public static function owns(Form $form, string $path): bool
    {
        return self::within(self::directory($form), $path);
    }

    /**
     * Whether a path is a file directly in a directory, with nothing that
     * could step out of it.
     */
    protected static function within(string $directory, string $path): bool
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0")) {
            return false;
        }

        return str_starts_with($path, $directory.'/') && ! str_contains(substr($path, strlen($directory) + 1), '/');
    }

    /**
     * The stored paths of a submission's file field that belong to its form
     * (see owns()); download links, attachments and deletion use these only.
     * Under a tenant directory, a file stored before it existed (directly
     * under "uploads.directory") still counts: it was checked against the
     * form when submitted.
     *
     * @return array<int, string>
     */
    public static function filesOf(FormSubmission $submission, string $field): array
    {
        $form = $submission->form;

        if (! $form instanceof Form) {
            return [];
        }

        $legacy = self::tenantKey() !== null ? self::configuredRoot().'/'.$form->getKey() : null;

        return array_values(array_filter(
            self::files($submission->value($field)),
            fn (string $path): bool => self::owns($form, $path) || ($legacy !== null && self::within($legacy, $path)),
        ));
    }

    /**
     * A signed download URL for a file of a submission, valid for config
     * "uploads.link_minutes" (null: no expiry).
     */
    public static function url(FormSubmission $submission, string $field, int $index = 0): ?string
    {
        if (! app('router')->has('packstub-form-builder.file')) {
            return null;
        }

        $parameters = [
            'submission' => $submission->getKey(),
            'field' => $field,
            'index' => $index,
        ];
        $minutes = config('packstub-form-builder.uploads.link_minutes', 1440);

        return is_numeric($minutes) && (int) $minutes > 0
            ? URL::temporarySignedRoute('packstub-form-builder.file', now()->addMinutes((int) $minutes), $parameters)
            : URL::signedRoute('packstub-form-builder.file', $parameters);
    }

    /**
     * Delete every file a submission holds.
     */
    public static function deleteFor(FormSubmission $submission): void
    {
        $disk = Storage::disk(self::disk());

        foreach ($submission->fields ?? [] as $key => $meta) {
            if (($meta['type'] ?? null) !== 'file') {
                continue;
            }

            foreach (self::filesOf($submission, (string) $key) as $path) {
                $disk->delete($path);
            }
        }
    }
}
