<?php

namespace App\Filament\Pages;

use App\Models\PushToken;
use App\Models\User;
use App\Services\Push\ExpoPushService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SendPush extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|\BackedEnum|null $activeNavigationIcon = Heroicon::BellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Push notifications';

    protected static ?string $title = 'Send push notification';

    protected static ?string $slug = 'send-push';

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'audience' => 'selected',
            'user_ids' => [],
            'title' => '',
            'body' => '',
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Audience')
                    ->description('Requires the user to have opened the app and allowed notifications.')
                    ->schema([
                        Select::make('audience')
                            ->label('Send to')
                            ->options([
                                'selected' => 'Selected users',
                                'all_tokens' => 'Everyone with a registered device',
                            ])
                            ->native(false)
                            ->live()
                            ->required(),
                        Select::make('user_ids')
                            ->label('Users')
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->options(fn (): array => User::query()
                                ->orderBy('name')
                                ->limit(400)
                                ->get(['id', 'name', 'phone', 'email'])
                                ->mapWithKeys(fn (User $user): array => [
                                    $user->id => trim($user->name.' · '.($user->phone ?: $user->email)),
                                ])
                                ->all())
                            ->visible(fn (callable $get): bool => $get('audience') === 'selected')
                            ->required(fn (callable $get): bool => $get('audience') === 'selected'),
                    ]),
                Section::make('Message')
                    ->schema([
                        TextInput::make('title')->required()->maxLength(80),
                        Textarea::make('body')->required()->rows(4)->maxLength(240),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('send')
            ->footer([
                Actions::make([
                    Action::make('send')
                        ->label('Send notification')
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->submit('send'),
                ])
                    ->alignment(Alignment::Start)
                    ->key('form-actions'),
            ]);
    }

    public function send(ExpoPushService $push): void
    {
        $data = $this->form->getState();
        $title = (string) $data['title'];
        $body = (string) $data['body'];

        $userIds = match ($data['audience']) {
            'all_tokens' => PushToken::query()->distinct()->pluck('user_id')->map(fn ($id): int => (int) $id)->all(),
            default => array_map('intval', $data['user_ids'] ?? []),
        };

        if ($userIds === []) {
            Notification::make()->danger()->title('No recipients')->body('Pick users or wait until devices register a push token.')->send();

            return;
        }

        $sent = $push->notifyUsers(
            $userIds,
            $title,
            $body,
            ['type' => 'admin'],
            kind: 'admin',
        );

        Notification::make()
            ->success()
            ->title('Notification queued')
            ->body($sent.' device'.($sent === 1 ? '' : 's').' · '.count($userIds).' user'.(count($userIds) === 1 ? '' : 's'))
            ->send();

        $this->form->fill([
            'audience' => $data['audience'],
            'user_ids' => $data['audience'] === 'selected' ? ($data['user_ids'] ?? []) : [],
            'title' => '',
            'body' => '',
        ]);
    }
}
