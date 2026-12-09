<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\Filament\Resources\FormResource\Pages\ListForms;
use Packstub\FormBuilder\Filament\SubmissionsExport;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;

use function Pest\Livewire\livewire;

it('keeps a field label that looks like a formula as text in the Excel export', function (): void {
    $form = Form::query()->create([
        'name' => 'Labels',
        'slug' => 'labels',
        'fields' => [field('text', '=HYPERLINK("http://evil.test","x")', ['key' => 'name'])],
    ]);
    app(Submitter::class)->submit($form, ['name' => 'Ada'], (new SubmissionContext)->trusted());

    $path = tempnam(sys_get_temp_dir(), 'fb').'.xlsx';
    SubmissionsExport::writeXlsx($form, $form->submissions()->getQuery(), $path);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($sheet)->not->toContain('<f>');
});

it('imports only an uploaded file, never a path on the disk', function (): void {
    Filament::setCurrentPanel('admin');
    $this->actingAs(createUser());
    Storage::fake();
    Storage::put('secrets/form.json', json_encode(['name' => 'Stolen', 'fields' => []]));

    livewire(ListForms::class)
        ->callAction('importJson', data: ['file' => ['a1b2' => 'secrets/form.json']]);

    expect(Form::query()->where('name', 'Stolen')->exists())->toBeFalse();
});
