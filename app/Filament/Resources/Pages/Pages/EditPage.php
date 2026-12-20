<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Enums\BlockType;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Models\PageBlock;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Edits a page and its blocks. The blocks live in page_blocks; the form edits them as one
 * Builder field, and saving writes them back in the order shown.
 */
class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    private const TRANSLATABLE = ['title', 'summary', 'seo_title', 'seo_description'];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view_on_site')
                ->label(__('admin.actions.view_on_site'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => $this->page()->publicUrl(app()->getLocale()))
                ->openUrlInNewTab(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $page = $this->page();

        foreach (self::TRANSLATABLE as $attribute) {
            $data[$attribute] = $page->getTranslations($attribute);
        }

        $data['blocks'] = $page->blocks()->get()
            ->mapWithKeys(fn (PageBlock $block): array => [(string) Str::uuid() => [
                'type' => $block->type->value,
                'data' => ($block->data ?? []) + ['is_visible' => $block->is_visible],
            ]])
            ->all();

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Page $record */
        $blocks = array_values((array) ($data['blocks'] ?? []));
        unset($data['blocks']);

        foreach (self::TRANSLATABLE as $attribute) {
            $data[$attribute] = array_filter((array) ($data[$attribute] ?? []), fn (mixed $text): bool => filled($text));
        }

        DB::transaction(function () use ($record, $data, $blocks): void {
            $record->update($data);
            $record->blocks()->delete();

            foreach ($blocks as $sort => $block) {
                $fields = (array) ($block['data'] ?? []);
                $visible = (bool) ($fields['is_visible'] ?? true);
                unset($fields['is_visible']);

                $record->blocks()->create([
                    'type' => BlockType::from((string) $block['type']),
                    'data' => $fields,
                    'is_visible' => $visible,
                    'sort' => $sort,
                ]);
            }
        });

        return $record->refresh();
    }

    private function page(): Page
    {
        $record = $this->getRecord();
        assert($record instanceof Page);

        return $record;
    }
}
