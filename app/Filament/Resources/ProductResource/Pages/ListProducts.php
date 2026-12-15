<?php

namespace App\Filament\Resources\ProductResource\Pages;

use Filament\Schemas\Components\Tabs\Tab;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Actions\CreateAction;
use App\Models\User;
use App\Services\ProductListSegments;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Products';

    public function getTitle(): string|Htmlable
    {
        return __(static::$title);
    }

    /**
     * Chip label and dot colour for each segment. A null dot shows no dot.
     *
     * @var array<string, array{label: string, dot: ?string}>
     */
    private const array TABS = [
        'all' => ['label' => 'All', 'dot' => null],
        'good' => ['label' => 'Good to buy', 'dot' => 'good'],
        'lowest' => ['label' => 'At lowest price', 'dot' => 'good'],
        'pricey' => ['label' => 'Pricey', 'dot' => 'bad'],
        'alerts' => ['label' => 'Has alert', 'dot' => 'alert'],
        'attention' => ['label' => 'Needs attention', 'dot' => 'warn'],
        'paused' => ['label' => 'Paused', 'dot' => null],
    ];

    private ?ProductListSegments $segments = null;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, \Filament\Schemas\Components\Tabs\Tab>
     */
    public function getTabs(): array
    {
        $segments = $this->segments();
        $tabs = [];

        foreach (self::TABS as $key => $tab) {
            $tabs[$key] = Tab::make(__($tab['label']))
                ->badge($segments->count($key))
                ->extraAttributes(['class' => 'pb-chip'.($tab['dot'] ? ' pb-chip--'.$tab['dot'] : '')]);

            if ($key !== 'all') {
                $tabs[$key]->modifyQueryUsing(
                    fn (Builder $query): Builder => $query->whereKey($segments->ids($key))
                );
            }
        }

        return $tabs;
    }

    private function segments(): ProductListSegments
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->segments ??= new ProductListSegments($user);
    }
}
