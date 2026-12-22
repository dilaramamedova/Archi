<?php

namespace App\Filament\Resources\SubCategoryResource\Pages;

use App\Filament\Resources\SubCategoryResource;
use App\Models\SubCategory;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditSubCategory extends EditRecord
{
    protected static string $resource = SubCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }

    /** The virtual «Yönləndirmə hədəfi» field reads card_settings (TZ «Kataloq — yekun» §5). */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $target = $this->getRecord()->redirectTarget();
        $data['redirect_to'] = $target ? $target['type'].':'.$target['slug'] : null;

        return $data;
    }

    /** …and writes it back into card_settings without touching the card's other keys. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('redirect_to', $data)) {
            $value = $data['redirect_to'];
            unset($data['redirect_to']);

            /** @var SubCategory $record */
            $record = $this->getRecord();
            [$type, $slug] = is_string($value) && str_contains($value, ':') ? explode(':', $value, 2) : [null, null];
            $record->setRedirectTarget($type, $slug);
            $data['card_settings'] = $record->card_settings;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var SubCategory $record */
        $record = $this->getRecord();
        $moved = $record->moveProductsToRedirectTarget();

        if ($moved > 0) {
            Notification::make()
                ->title("{$moved} məhsul hədəf sinfə köçürüldü")
                ->success()
                ->send();
        }
    }
}
