<?php

namespace Packstub\FormBuilder\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\FormBuilder;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;
use Packstub\FormBuilder\Uploads\Uploads;

/**
 * Apply the retention settings: delete submissions (and their files) older
 * than a form's "retention_days" (or config "submissions.retention_days"),
 * strip the IP address and user agent from those older than
 * "submissions.anonymize_after_days", drop old webhook deliveries, and
 * delete uploads no submission holds once they are older than
 * "uploads.orphan_days" (a form that doesn't store submissions, a post that
 * failed validation). Schedule it daily.
 */
class PruneCommand extends Command
{
    protected $signature = 'form-builder:prune {--dry-run : Report what would go without deleting anything}';

    protected $description = 'Delete old submissions and anonymise older ones, per the retention settings.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $deleted = 0;
        $anonymized = 0;

        /** @var Form $form */
        foreach (FormBuilder::formModel()::query()->withoutGlobalScopes()->cursor() as $form) {
            $days = $form->retentionDays();

            if ($days === null) {
                continue;
            }

            // Receipts go with the same retention; their files are then
            // unused and go with the orphans.
            $dry || $form->receipts()->where('created_at', '<', now()->subDays($days))->delete();

            $query = $form->submissions()->where('created_at', '<', now()->subDays($days));

            if ($dry) {
                $deleted += $query->count();

                continue;
            }

            /** @var FormSubmission $submission */
            foreach ($query->cursor() as $submission) {
                $submission->delete();
                $deleted++;
            }
        }

        $anonymizeAfter = (int) config('packstub-form-builder.submissions.anonymize_after_days', 0);

        if ($anonymizeAfter > 0) {
            $query = FormBuilder::submissionModel()::query()
                ->where('created_at', '<', now()->subDays($anonymizeAfter))
                ->where(fn ($query) => $query->whereNotNull('ip')->orWhereNotNull('user_agent'));

            $anonymized = $dry ? $query->count() : $query->update(['ip' => null, 'user_agent' => null]);
        }

        $orphans = $this->pruneOrphanUploads($dry) + $this->pruneDeletedForms($dry);

        $keepDeliveries = (int) config('packstub-form-builder.webhooks.keep_days', 30);

        if ($keepDeliveries > 0 && ! $dry) {
            FormBuilder::webhookDeliveryModel()::query()->where('created_at', '<', now()->subDays($keepDeliveries))->delete();
        }

        $this->info(($dry ? 'Would delete ' : 'Deleted ')."{$deleted} submission(s), ".($dry ? 'would anonymise ' : 'anonymised ')."{$anonymized}, ".($dry ? 'would delete ' : 'deleted ')."{$orphans} unused upload(s).");

        return self::SUCCESS;
    }

    /**
     * Delete the files in each form's uploads directory that no submission
     * or receipt of the form holds and that are older than "uploads.orphan_days".
     */
    protected function pruneOrphanUploads(bool $dry): int
    {
        $days = (int) config('packstub-form-builder.uploads.orphan_days', 7);

        if ($days <= 0) {
            return 0;
        }

        $disk = Storage::disk(Uploads::disk());
        $before = now()->subDays($days)->getTimestamp();
        $count = 0;

        /** @var Form $form */
        foreach (FormBuilder::formModel()::query()->withoutGlobalScopes()->cursor() as $form) {
            $files = $disk->files(Uploads::directory($form));

            if ($files === []) {
                continue;
            }

            $held = [];

            /** @var FormSubmission $submission */
            foreach ($form->submissions()->cursor() as $submission) {
                foreach ($submission->fields ?? [] as $key => $meta) {
                    if (($meta['type'] ?? null) === 'file') {
                        foreach (Uploads::files($submission->value((string) $key)) as $path) {
                            $held[$path] = true;
                        }
                    }
                }
            }

            foreach ($form->receipts()->whereNotNull('files')->cursor() as $receipt) {
                foreach ($receipt->files ?? [] as $path) {
                    $held[$path] = true;
                }
            }

            foreach ($files as $path) {
                if (isset($held[$path]) || $disk->lastModified($path) >= $before) {
                    continue;
                }

                $dry || $disk->delete($path);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Delete the uploads directories of forms that no longer exist (deleted
     * by a query or by the database, without the model event that takes
     * them along). Returns the number of files deleted. Only the current
     * tenant's directories: "tenants/" holds other tenants' forms.
     */
    protected function pruneDeletedForms(bool $dry): int
    {
        $disk = Storage::disk(Uploads::disk());
        $root = Uploads::root();
        $model = FormBuilder::formModel();
        $numeric = (new $model)->getKeyType() === 'int';
        $count = 0;

        foreach ($disk->directories($root) as $directory) {
            $key = basename($directory);

            if ($key === Uploads::TENANTS && $root === Uploads::configuredRoot()) {
                continue;
            }

            if (($numeric && ! ctype_digit($key)) || $model::query()->withoutGlobalScopes()->whereKey($key)->exists()) {
                continue;
            }

            $count += count($disk->allFiles($directory));
            $dry || $disk->deleteDirectory($directory);
        }

        return $count;
    }
}
