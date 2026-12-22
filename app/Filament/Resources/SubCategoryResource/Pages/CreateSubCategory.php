<?php

namespace App\Filament\Resources\SubCategoryResource\Pages;

use App\Filament\Resources\SubCategoryResource;
use App\Filament\Support\NameSlug;
use App\Models\SubCategory;
use Filament\Resources\Pages\CreateRecord;

class CreateSubCategory extends CreateRecord
{
    protected static string $resource = SubCategoryResource::class;

    /** The slug comes from the az name unless the admin typed one (TZ «Kataloq — yekun» §1). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['slug'] = NameSlug::forCreate($data, SubCategory::class);

        return $data;
    }
}
