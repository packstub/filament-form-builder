<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;
use Packstub\FormBuilder\Uploads\Uploads;
use Stancl\Tenancy\Tenancy;

require_once __DIR__.'/../Fixtures/Stancl/Tenancy.php';

function asStanclTenant(int|string|null $key): void
{
    $tenancy = new Tenancy;

    if ($key !== null) {
        $tenancy->initialized = true;
        $tenancy->tenant = new class($key)
        {
            public function __construct(private int|string $key) {}

            public function getTenantKey(): int|string
            {
                return $this->key;
            }
        };
    }

    app()->instance(Tenancy::class, $tenancy);
}

function tenantCvForm(): Form
{
    return Form::query()->create(['name' => 'CV', 'slug' => 'cv-'.Str::random(6), 'fields' => [field('file', 'CV', ['key' => 'cv'])]]);
}

function submitTenantCv(Form $form): FormSubmission
{
    return app(Submitter::class)->submit($form, [
        'cv' => [UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
    ], (new SubmissionContext)->trusted())->submission;
}

beforeEach(function (): void {
    Storage::fake('local');
});

afterEach(function (): void {
    app()->forgetInstance(Tenancy::class);
});

it('keeps the plain directory outside a tenant', function (): void {
    asStanclTenant(null);

    expect(Uploads::directory(tenantCvForm()))->toMatch('~^form-builder/\d+$~');
});

it('puts a tenant\'s uploads under its own directory when the disk is shared', function (): void {
    asStanclTenant('acme');
    $form = tenantCvForm();

    $path = submitTenantCv($form)->value('cv')[0];

    expect(Uploads::directory($form))->toBe('form-builder/tenants/acme/'.$form->getKey())
        ->and($path)->toStartWith('form-builder/tenants/acme/'.$form->getKey().'/');
    Storage::disk('local')->assertExists($path);
});

it('leaves the path alone when stancl\'s filesystem bootstrapper already separates the disk', function (): void {
    config([
        'tenancy.bootstrappers' => ['Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper'],
        'tenancy.filesystem.disks' => ['local', 'public'],
    ]);
    asStanclTenant('acme');

    expect(Uploads::directory(tenantCvForm()))->toMatch('~^form-builder/\d+$~');

    config(['packstub-form-builder.uploads.per_tenant' => true]);

    expect(Uploads::root())->toBe('form-builder/tenants/acme');
});

it('never adds a tenant directory when per_tenant is false', function (): void {
    config(['packstub-form-builder.uploads.per_tenant' => false]);
    asStanclTenant('acme');

    expect(Uploads::root())->toBe('form-builder');
});

it('does not let another tenant\'s form with the same id reach its files', function (): void {
    asStanclTenant('acme');
    $form = tenantCvForm();
    $acmeFile = submitTenantCv($form)->value('cv')[0];

    // Same database here, so the same form stands in for the other tenant's
    // form with the same id.
    asStanclTenant('globex');

    expect(Uploads::owns($form, $acmeFile))->toBeFalse();

    $form->delete();

    Storage::disk('local')->assertExists($acmeFile);
});

it('prunes only the current tenant\'s directories, and central prune skips tenants', function (): void {
    asStanclTenant('acme');
    $form = tenantCvForm();
    $acmeFile = submitTenantCv($form)->value('cv')[0];
    Form::query()->whereKey($form->getKey())->delete();

    asStanclTenant(null);
    $this->artisan('form-builder:prune')->assertSuccessful();
    Storage::disk('local')->assertExists($acmeFile);

    asStanclTenant('globex');
    $this->artisan('form-builder:prune')->assertSuccessful();
    Storage::disk('local')->assertExists($acmeFile);

    asStanclTenant('acme');
    $this->artisan('form-builder:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing($acmeFile);
});

it('still serves a tenant\'s files stored before the tenant directory, but never deletes the shared directory', function (): void {
    asStanclTenant(null);
    $form = tenantCvForm();
    $submission = submitTenantCv($form);
    $oldFile = $submission->value('cv')[0];
    $neighbour = 'form-builder/'.$form->getKey().'/'.Str::ulid().'__other.pdf';
    Storage::disk('local')->put($neighbour, 'x');

    asStanclTenant('acme');

    expect(Uploads::filesOf($submission->fresh(), 'cv'))->toBe([$oldFile])
        ->and(Uploads::owns($form, $oldFile))->toBeFalse();

    $form->delete();

    Storage::disk('local')->assertExists($neighbour);
});
