<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Pages\Pages\ManagePages;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Content pages such as About, Terms, Privacy and Refund policy, at /pages/{slug}.
 */
class PageResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

    protected static ?string $model = Page::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function getNavigationGroup(): ?string
    {
        return __('Site content');
    }

    /**
     * Keep one public address and publication status for both languages. Editors can add
     * the Bangla translation after the English content.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('slug')->required()->alphaDash()->maxLength(80)->unique(ignoreRecord: true)->helperText(__('The page lives at /pages/{slug}.')),
            Toggle::make('is_published')->label(__('Published'))->inline(false),
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make(__('English'))->schema([
                    TextInput::make('title')->required()->maxLength(150),
                    MarkdownEditor::make('body')->required()->maxLength(100_000),
                ]),
                Tab::make(__('Bangla'))->schema([
                    TextInput::make('title_bn')->label(__('Title'))->maxLength(150),
                    MarkdownEditor::make('body_bn')->label(__('Body'))->maxLength(100_000)->helperText(__('Leave empty to show the English text.')),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('slug')->color('gray')->prefix('/pages/'),
                IconColumn::make('is_published')->label(__('Published'))->boolean(),
                TextColumn::make('updated_at')->label(__('Updated'))->since(),
            ])
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Page $record) => route('pages.show', $record), shouldOpenInNewTab: true)
                    ->visible(fn (Page $record) => $record->is_published),
                EditAction::make()->mutateDataUsing(fn (array $data, Page $record) => self::stampPublished($data, $record)),
                DeleteAction::make(),
            ]);
    }

    /**
     * Record when a page was first published.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function stampPublished(array $data, ?Page $record = null): array
    {
        if (($data['is_published'] ?? false) && $record?->published_at === null) {
            $data['published_at'] = now();
        }

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManagePages::route('/')];
    }
}
