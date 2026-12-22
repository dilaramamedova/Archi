<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Resources\CategoryResource;
use App\Filament\Support\NameSlug;
use App\Models\Category;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    /** A numeric slug (the old hook wrote the parent's ID) is replaced by one from the az name. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['slug'] = NameSlug::forCreate($data, Category::class);

        return $data;
    }
}
