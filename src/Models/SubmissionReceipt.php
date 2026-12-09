<?php

namespace Packstub\FormBuilder\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a form that doesn't store submissions keeps of one it accepted: the
 * share link, the user and the fingerprint its limits count, and the
 * uploads a sink was handed, which `form-builder:prune` leaves alone. No
 * answers.
 *
 * @property int $id
 * @property int $form_id
 * @property ?int $share_link_id
 * @property ?int $user_id
 * @property ?string $fingerprint
 * @property ?array<int, string> $files
 * @property ?Carbon $created_at
 */
class SubmissionReceipt extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'files' => 'array',
    ];

    public function getTable(): string
    {
        return (string) config('packstub-form-builder.tables.receipts', 'form_builder_receipts');
    }
}
