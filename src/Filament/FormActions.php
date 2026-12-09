<?php

namespace Packstub\FormBuilder\Filament;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Livewire;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\IconPosition;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Packstub\FormBuilder\Filament\Resources\FormResource;
use Packstub\FormBuilder\FormBuilder;
use Packstub\FormBuilder\FormBuilderPlugin;
use Packstub\FormBuilder\Livewire\FormBuilderForm;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\ShareLink;
use Packstub\FormBuilder\Notifications\ChannelMessage;
use Packstub\FormBuilder\Submissions\SubmissionResult;
use Packstub\FormBuilder\Templates\Templates;
use Packstub\FormBuilder\Webhooks\OutboundUrl;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The actions of the Forms resource: share, preview, duplicate, export,
 * import and "use a template".
 */
class FormActions
{
    /**
     * The public link, the availability window and the embed snippets; on a
     * private form, a new share link (label, expiry, cap) listed under
     * Share links, where it can be revoked.
     */
    public static function share(): Action
    {
        return Action::make('share')
            ->label(__('packstub-form-builder::form-builder.share.action'))
            ->icon('heroicon-o-share')
            ->color('gray')
            ->modalHeading(fn (Form $record): string => __('packstub-form-builder::form-builder.share.heading', ['form' => $record->name]))
            ->modalSubmitActionLabel(fn (Form $record): string => $record->isPrivate()
                ? __('packstub-form-builder::form-builder.share.generate')
                : __('packstub-form-builder::form-builder.share.save'))
            ->modalCancelActionLabel(__('filament::components/modal.actions.close.label'))
            ->modalWidth('2xl')
            ->fillForm(fn (Form $record): array => [
                'opens_at' => $record->opens_at,
                'closes_at' => $record->closes_at,
                'label' => null,
                'expires_at' => null,
                'max_submissions' => null,
            ])
            ->schema(fn (Form $record): array => [
                TextEntry::make('link')
                    ->label(__('packstub-form-builder::form-builder.share.link'))
                    ->helperText(__('packstub-form-builder::form-builder.share.link_hint'))
                    ->state(fn (): string => $record->pageUrl() ?? '—')
                    ->copyable()
                    ->copyableState(fn (string $state): string => $state)
                    ->copyMessage(__('packstub-form-builder::form-builder.embed.copied'))
                    ->icon('heroicon-o-clipboard')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(__('packstub-form-builder::form-builder.embed.copy'))
                    ->fontFamily(FontFamily::Mono)
                    ->formatStateUsing(fn (string $state): string => nl2br(e($state)))
                    ->html()
                    ->columnSpanFull()
                    ->visible(! $record->isPrivate()),
                TextEntry::make('private')
                    ->hiddenLabel()
                    ->state(__('packstub-form-builder::form-builder.share.private_link_hint'))
                    ->columnSpanFull()
                    ->visible($record->isPrivate()),
                TextInput::make('label')
                    ->label(__('packstub-form-builder::form-builder.share.label'))
                    ->placeholder(__('packstub-form-builder::form-builder.share.label_placeholder'))
                    ->maxLength(255)
                    ->visible($record->isPrivate()),
                DateTimePicker::make('expires_at')
                    ->label(__('packstub-form-builder::form-builder.share.expires_at'))
                    ->helperText(__('packstub-form-builder::form-builder.share.expires_at_hint'))
                    ->native()
                    ->visible($record->isPrivate()),
                TextInput::make('max_submissions')
                    ->label(__('packstub-form-builder::form-builder.share.max_submissions'))
                    ->helperText(__('packstub-form-builder::form-builder.share.max_submissions_hint'))
                    ->integer()
                    ->minValue(1)
                    // Counted from stored submissions.
                    ->visible($record->isPrivate() && $record->store_submissions),
                DateTimePicker::make('opens_at')
                    ->label(__('packstub-form-builder::form-builder.fields.opens_at'))
                    ->native(),
                DateTimePicker::make('closes_at')
                    ->label(__('packstub-form-builder::form-builder.fields.closes_at'))
                    ->native()
                    ->after('opens_at'),
                TextEntry::make('iframe')
                    ->label(__('packstub-form-builder::form-builder.embed.iframe'))
                    ->state(fn (): string => FormResource::iframeSnippet($record))
                    ->copyable()
                    ->copyableState(fn (string $state): string => $state)
                    ->copyMessage(__('packstub-form-builder::form-builder.embed.copied'))
                    ->icon('heroicon-o-clipboard')
                    ->iconPosition(IconPosition::After)
                    ->tooltip(__('packstub-form-builder::form-builder.embed.copy'))
                    ->fontFamily(FontFamily::Mono)
                    ->formatStateUsing(fn (string $state): string => nl2br(e($state)))
                    ->html()
                    ->columnSpanFull(),
            ])
            ->action(function (Form $record, array $data): void {
                $record->update([
                    'opens_at' => $data['opens_at'] ?? null,
                    'closes_at' => $data['closes_at'] ?? null,
                ]);

                if (! $record->isPrivate()) {
                    Notification::make()
                        ->title($record->pageUrl() ?? __('packstub-form-builder::form-builder.share.link'))
                        ->success()
                        ->send();

                    return;
                }

                $link = static::createShareLink($record, $data);

                Notification::make()
                    ->title(__('packstub-form-builder::form-builder.share.created'))
                    ->body($link->url())
                    ->success()
                    ->persistent()
                    ->send();
            })
            ->visible(fn (Form $record): bool => $record->pageUrl() !== null);
    }

    /**
     * @param  array<string, mixed>  $data  label, expires_at, max_submissions
     */
    public static function createShareLink(Form $form, array $data): ShareLink
    {
        /** @var ShareLink $link */
        $link = $form->shareLinks()->create([
            'label' => filled($data['label'] ?? null) ? (string) $data['label'] : null,
            'expires_at' => filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at']) : null,
            'max_submissions' => filled($data['max_submissions'] ?? null) ? max(1, (int) $data['max_submissions']) : null,
            'user_id' => auth()->id(),
        ]);

        return $link;
    }

    /**
     * The public link, or for a private form a signed link to the hosted
     * page (kept from 1.2; the Share action now creates share links).
     */
    public static function linkFor(Form $form, mixed $expiresAt): ?string
    {
        if (! $form->isPrivate()) {
            return $form->pageUrl();
        }

        $until = null;

        if (filled($expiresAt)) {
            try {
                $until = Carbon::parse($expiresAt);
            } catch (\Throwable) {
                $until = null;
            }
        }

        return $form->shareUrl($until);
    }

    /**
     * The form as the visitor sees it, from the builder's current, unsaved
     * state: the Livewire renderer in a modal, submissions not stored.
     */
    public static function preview(): Action
    {
        return Action::make('preview')
            ->label(__('packstub-form-builder::form-builder.actions.preview'))
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->modalHeading(__('packstub-form-builder::form-builder.actions.preview'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('filament::components/modal.actions.close.label'))
            ->modalWidth('3xl')
            ->slideOver()
            ->schema(fn ($livewire): array => [
                Livewire::make(FormBuilderForm::class, [
                    'form' => static::previewDefinition($livewire),
                    'preview' => true,
                ])->key('form-builder-preview-'.Str::random(6)),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function previewDefinition(mixed $livewire): array
    {
        $state = data_get($livewire, 'data');

        if (! is_array($state)) {
            try {
                $state = $livewire->getSchema('form')?->getRawState() ?? [];
            } catch (\Throwable) {
                $state = [];
            }
        }

        $state = $state instanceof Arrayable ? $state->toArray() : (array) $state;
        $settings = is_array($state['settings'] ?? null) ? $state['settings'] : [];

        return [
            'name' => (string) ($state['name'] ?? 'Preview'),
            'slug' => 'preview-'.Str::slug((string) ($state['slug'] ?? $state['name'] ?? 'form')),
            'description' => $state['description'] ?? null,
            'fields' => is_array($state['fields'] ?? null) ? array_values($state['fields']) : [],
            'submit_label' => $state['submit_label'] ?? null,
            'success_message' => $state['success_message'] ?? null,
            'store_submissions' => false,
            'settings' => [...$settings, 'password' => null, 'captcha' => 'none', 'require_login' => false, 'one_per_person' => false, 'max_submissions' => null, 'honeypot' => false, 'min_seconds' => 0, 'custom_js' => null],
        ];
    }

    public static function duplicate(): Action
    {
        return Action::make('duplicate')
            ->label(__('packstub-form-builder::form-builder.actions.duplicate'))
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->schema(fn (Form $record): array => [
                TextInput::make('name')
                    ->label(__('packstub-form-builder::form-builder.fields.name'))
                    ->default($record->name.' (copy)')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (Form $record, array $data): void {
                $copy = static::createFrom([...$record->toPortable(), 'name' => $data['name'], 'is_active' => false]);

                Notification::make()->title(__('packstub-form-builder::form-builder.actions.duplicated'))->success()->send();

                redirect(FormBuilderPlugin::get()->getResource()::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function export(): Action
    {
        return Action::make('exportJson')
            ->label(__('packstub-form-builder::form-builder.actions.export'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn (Form $record): StreamedResponse => response()->streamDownload(
                fn () => print json_encode(['packstub-form-builder' => 1, 'form' => $record->toPortable()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $record->slug.'.form.json',
                ['Content-Type' => 'application/json'],
            ));
    }

    public static function import(): Action
    {
        return Action::make('importJson')
            ->label(__('packstub-form-builder::form-builder.actions.import'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->schema([
                FileUpload::make('file')
                    ->label(__('packstub-form-builder::form-builder.actions.import_file'))
                    ->acceptedFileTypes(['application/json', 'text/plain'])
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $file = $data['file'] ?? null;
                // Only the file just uploaded: a string here comes from the browser.
                $contents = $file instanceof TemporaryUploadedFile ? $file->get() : null;
                $decoded = is_string($contents) ? json_decode($contents, true) : null;
                $definition = is_array($decoded) ? ($decoded['form'] ?? $decoded) : null;

                if (! is_array($definition) || ! isset($definition['name'])) {
                    Notification::make()->title(__('packstub-form-builder::form-builder.actions.import_invalid'))->danger()->send();

                    return;
                }

                $form = static::createFrom(static::sanitizeImport($definition));

                Notification::make()->title(__('packstub-form-builder::form-builder.actions.imported'))->success()->send();

                redirect(FormBuilderPlugin::get()->getResource()::getUrl('edit', ['record' => $form]));
            });
    }

    public static function useTemplate(): Action
    {
        return Action::make('useTemplate')
            ->label(__('packstub-form-builder::form-builder.templates.action'))
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->modalHeading(__('packstub-form-builder::form-builder.templates.heading'))
            ->schema([
                Select::make('template')
                    ->label(__('packstub-form-builder::form-builder.templates.template'))
                    ->options(fn (): array => Templates::options())
                    ->searchable()
                    ->required()
                    ->live()
                    ->native(false)
                    ->afterStateUpdated(fn (?string $state, $set) => $set('name', Templates::find((string) $state)['name'] ?? null)),
                TextInput::make('name')
                    ->label(__('packstub-form-builder::form-builder.templates.name'))
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data): void {
                $template = Templates::find((string) $data['template']);

                if ($template === null) {
                    return;
                }

                $form = static::createFrom([...$template['form'], 'name' => $data['name']]);

                Notification::make()->title(__('packstub-form-builder::form-builder.templates.created'))->success()->send();

                redirect(FormBuilderPlugin::get()->getResource()::getUrl('edit', ['record' => $form]));
            });
    }

    /**
     * Drop what the editor would not accept from an imported definition, so
     * a file can't carry settings past the panel's validation: users who
     * can't be picked here, URLs that aren't http(s) or reach private
     * networks, invalid addresses, a sender address or custom code the
     * panel doesn't allow.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function sanitizeImport(array $definition): array
    {
        $email = fn (mixed $value): bool => is_string($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
        $emails = fn (mixed $values): array => array_values(array_filter(is_array($values) ? $values : [], $email));
        $webUrl = fn (mixed $value): bool => is_string($value) && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true) && filter_var($value, FILTER_VALIDATE_URL) !== false;

        if (isset($definition['redirect_url']) && ! (is_string($definition['redirect_url']) && SubmissionResult::isSafeRedirect($definition['redirect_url']))) {
            unset($definition['redirect_url']);
        }

        if (array_key_exists('notification_emails', $definition)) {
            $definition['notification_emails'] = $emails($definition['notification_emails']);
        }

        $settings = is_array($definition['settings'] ?? null) ? $definition['settings'] : [];

        foreach (['notify_cc', 'notify_bcc'] as $key) {
            if (array_key_exists($key, $settings)) {
                $settings[$key] = $emails($settings[$key]);
            }
        }

        if (array_key_exists('notify_from_email', $settings) && (! FormBuilder::allowsCustomFrom() || ! $email($settings['notify_from_email']))) {
            unset($settings['notify_from_email']);
        }

        if (array_key_exists('notify_users', $settings)) {
            $allowed = app(FormBuilder::class)->currentPanelUsers()->map(fn ($user): string => (string) $user->getKey())->all();
            $settings['notify_users'] = array_values(array_filter(
                is_array($settings['notify_users']) ? $settings['notify_users'] : [],
                fn (mixed $id): bool => (is_int($id) || is_string($id)) && in_array((string) $id, $allowed, true),
            ));
        }

        if (array_key_exists('webhook_url', $settings) && ! ($webUrl($settings['webhook_url']) && OutboundUrl::allows($settings['webhook_url']))) {
            unset($settings['webhook_url']);
        }

        if (isset($settings['webhook_method']) && ! in_array($settings['webhook_method'], ['POST', 'PUT', 'PATCH'], true)) {
            unset($settings['webhook_method']);
        }

        if (array_key_exists('channels', $settings)) {
            $settings['channels'] = array_values(array_filter(
                is_array($settings['channels']) ? $settings['channels'] : [],
                fn (mixed $channel): bool => is_array($channel)
                    && in_array($channel['provider'] ?? null, ChannelMessage::PROVIDERS, true)
                    && $webUrl($channel['url'] ?? null)
                    && str_starts_with((string) $channel['url'], 'https://')
                    && OutboundUrl::allows((string) $channel['url']),
            ));
        }

        foreach (['page_image', 'page_logo'] as $key) {
            if (array_key_exists($key, $settings) && ! $webUrl($settings[$key])) {
                unset($settings[$key]);
            }
        }

        if (! FormBuilder::allowsCustomCss() || ! is_string($settings['custom_css'] ?? '') || mb_strlen((string) ($settings['custom_css'] ?? '')) > 5000) {
            unset($settings['custom_css']);
        }

        if (! FormBuilder::allowsCustomJs() || ! is_string($settings['custom_js'] ?? '') || mb_strlen((string) ($settings['custom_js'] ?? '')) > 2000) {
            unset($settings['custom_js']);
        }

        if (array_key_exists('settings', $definition)) {
            $definition['settings'] = $settings;
        }

        return $definition;
    }

    /**
     * Save a form from a portable array with a slug that is free.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function createFrom(array $definition): Form
    {
        $form = Form::fromArray($definition);
        $base = Str::slug((string) ($definition['slug'] ?? $form->name)) ?: 'form';
        $slug = $base;
        $suffix = 2;
        $model = FormBuilder::formModel();

        while ($model::query()->withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        $form->slug = $slug;
        $form->save();

        return $form;
    }
}
