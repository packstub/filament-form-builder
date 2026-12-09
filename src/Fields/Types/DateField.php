<?php

namespace Packstub\FormBuilder\Fields\Types;

use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Carbon;
use Packstub\FormBuilder\Fields\Field;
use Packstub\FormBuilder\Fields\ValidationRules;

class DateField extends InputField
{
    public static function id(): string
    {
        return 'date';
    }

    public function icon(): string
    {
        return 'heroicon-o-calendar';
    }

    public function ruleCategory(): ?string
    {
        return ValidationRules::CATEGORY_DATE;
    }

    public function hasPlaceholder(): bool
    {
        return false;
    }

    public function inputType(): string
    {
        return 'date';
    }

    public function editorSchema(): array
    {
        return [
            DatePicker::make('min')
                ->label(__('packstub-form-builder::form-builder.editor.min_date'))
                ->native(),
            DatePicker::make('max')
                ->label(__('packstub-form-builder::form-builder.editor.max_date'))
                ->native(),
        ];
    }

    public function inputAttributes(Field $field): array
    {
        return array_filter([
            'min' => $field->option('min'),
            'max' => $field->option('max'),
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * How the value is stored, whatever format it was posted in.
     */
    protected function storedFormat(): string
    {
        return 'Y-m-d';
    }

    /**
     * How the value shows in the panel, the emails and the exports.
     */
    protected function displayFormat(): string
    {
        return (string) config('packstub-form-builder.formats.date', 'Y-m-d');
    }

    public function normalize(mixed $value, Field $field): mixed
    {
        $value = parent::normalize($value, $field);

        if (! is_string($value) || $value === '') {
            return $value;
        }

        try {
            return Carbon::parse($value)->format($this->storedFormat());
        } catch (\Throwable) {
            return $value;
        }
    }

    public function format(mixed $value, Field $field): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        try {
            return Carbon::parse($value)->format($this->displayFormat());
        } catch (\Throwable) {
            return $value;
        }
    }

    public function rules(Field $field): array
    {
        $rules = ['date'];

        if (filled($min = $field->option('min'))) {
            $rules[] = 'after_or_equal:'.$min;
        }

        if (filled($max = $field->option('max'))) {
            $rules[] = 'before_or_equal:'.$max;
        }

        return $rules;
    }

    public function formComponent(Field $field): Component
    {
        $input = DatePicker::make($field->key)->native();

        if (filled($min = $field->option('min'))) {
            $input->minDate($min);
        }

        if (filled($max = $field->option('max'))) {
            $input->maxDate($max);
        }

        return $this->configure($input, $field);
    }
}
