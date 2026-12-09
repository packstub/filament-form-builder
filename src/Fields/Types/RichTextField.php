<?php

namespace Packstub\FormBuilder\Fields\Types;

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Component;
use Illuminate\Support\HtmlString;
use Packstub\FormBuilder\Fields\Field;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * A long answer with basic formatting: a rich editor in the Livewire
 * renderer, a plain text area elsewhere (no JavaScript needed). Stored as
 * HTML limited to a few safe tags, through a sanitizer of its own: the
 * value comes from anonymous visitors and the panel shows it as HTML.
 */
class RichTextField extends TextareaField
{
    public const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><s><ul><ol><li><a><h2><h3><h4><blockquote><code><pre>';

    public static function id(): string
    {
        return 'richtext';
    }

    public function icon(): string
    {
        return 'heroicon-o-document-text';
    }

    public function view(): string
    {
        return 'packstub-form-builder::fields.textarea';
    }

    public function normalize(mixed $value, Field $field): mixed
    {
        $value = parent::normalize($value, $field);

        if (! is_string($value)) {
            return $value;
        }

        // Plain text from the text area: keep the line breaks.
        if (! str_contains($value, '<')) {
            return nl2br(e($value));
        }

        return static::sanitize($value);
    }

    /**
     * The HTML kept from a visitor's answer: the tags of ALLOWED_TAGS with
     * no attribute but a link's http, https or mailto href. No handlers, no
     * styles, no other schemes, however they are spelled or encoded.
     */
    public static function sanitize(string $html): string
    {
        static $sanitizer = null;

        $sanitizer ??= new HtmlSanitizer(array_reduce(
            ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'code', 'pre'],
            fn (HtmlSanitizerConfig $config, string $tag): HtmlSanitizerConfig => $config->allowElement($tag),
            (new HtmlSanitizerConfig)
                ->allowElement('a', ['href'])
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks(false)
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->withMaxInputLength(-1),
        ));

        return $sanitizer->sanitize($html);
    }

    public function format(mixed $value, Field $field): string
    {
        return is_string($value) ? trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '</p>'], "\n", $value)))) : '';
    }

    public function display(mixed $value, Field $field): string|HtmlString
    {
        // Sanitized again: answers stored before 1.6 were cleaned less well.
        return is_string($value) ? new HtmlString(static::sanitize($value)) : '';
    }

    public function formComponent(Field $field): Component
    {
        return $this->configure(RichEditor::make($field->key)->toolbarButtons([
            'bold', 'italic', 'underline', 'strike', 'link', 'bulletList', 'orderedList', 'h2', 'h3', 'blockquote', 'undo', 'redo',
        ]), $field);
    }
}
