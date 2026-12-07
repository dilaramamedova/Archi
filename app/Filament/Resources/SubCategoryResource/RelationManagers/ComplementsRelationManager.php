<?php

declare(strict_types=1);

namespace App\Filament\Resources\SubCategoryResource\RelationManagers;

use App\Models\CalculatorMaterialNorm;
use App\Models\SubCategory;
use App\Models\SubCategoryComplement;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Tamamlayıcı siniflər» of a class (TZ Tamamlayıcı məhsullar 04.12.2026 §1): what the
 * product page's «Unutma, bunu da al» block offers next to this class's products.
 */
final class ComplementsRelationManager extends RelationManager
{
    protected static string $relationship = 'complements';

    protected static ?string $title = 'Tamamlayıcı siniflər';

    protected static ?string $modelLabel = 'Tamamlayıcı sinif';

    protected static ?string $pluralModelLabel = 'Tamamlayıcı siniflər';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('complement_sub_category_id')->label('Tamamlayıcı sinif')
                ->options(fn (): array => SubCategory::query()->where('is_active', true)->with('category.parent')->get()
                    ->sortBy(fn (SubCategory $c) => (string) $c->name)
                    ->mapWithKeys(fn (SubCategory $c): array => [$c->id => $c->name.' — '.($c->category?->parent?->name ?? $c->category?->name)])
                    ->all())
                ->searchable()
                ->required()
                ->rules([fn (): \Closure => function (string $attribute, $value, \Closure $fail) {
                    if ((int) $value === (int) $this->getOwnerRecord()->id) {
                        $fail('Sinif özünü tamamlaya bilməz.');
                    }
                }])
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('sub_category_id', $this->getOwnerRecord()->id))
                ->validationMessages(['unique' => 'Bu sinif artıq əlavə olunub.']),
            Forms\Components\Select::make('kind')->label('Növ')
                ->options(SubCategoryComplement::KINDS)
                ->default(SubCategoryComplement::RECOMMENDED)
                ->required(),
            Forms\Components\TextInput::make('sort_order')->label('Sıra')->numeric()->minValue(0)->default(0),
            Forms\Components\Select::make('calculator_material_norm_id')->label('Sərfiyyat norması')
                ->options(fn (): array => CalculatorMaterialNorm::query()->orderBy('id')->get()
                    ->mapWithKeys(fn (CalculatorMaterialNorm $n): array => [$n->id => (string) $n->name])->all())
                ->searchable()
                ->helperText('İstəyə görə: «Material sərfiyyatı və ehtiyatı» cədvəlindən — sonrakı mərhələdə «≈ N kg lazım olacaq» bununla hesablanacaq.'),
            Forms\Components\Textarea::make('quantity_rule')->label('Miqdar qaydası')->rows(2)
                ->placeholder('məs. 1 m² kafelə 4–5 kq yapışqan')
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['complement.category.parent', 'norm']))
            ->columns([
                Tables\Columns\TextColumn::make('complement.name')->label('Tamamlayıcı sinif')
                    ->description(fn (SubCategoryComplement $r): ?string => $r->complement?->category?->parent?->name),
                Tables\Columns\TextColumn::make('kind')->label('Növ')->badge()
                    ->formatStateUsing(fn (string $state): string => SubCategoryComplement::KINDS[$state] ?? $state)
                    ->color(fn (string $state): string => $state === SubCategoryComplement::REQUIRED ? 'warning' : 'gray'),
                Tables\Columns\TextColumn::make('quantity_rule')->label('Miqdar qaydası')->limit(50)->placeholder('—'),
                Tables\Columns\TextColumn::make('norm.name')->label('Norma')->placeholder('—'),
                Tables\Columns\TextColumn::make('sort_order')->label('Sıra')->sortable(),
            ])
            ->reorderable('sort_order')
            ->headerActions([Actions\CreateAction::make()])
            ->recordActions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }
}
