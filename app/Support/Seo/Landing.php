<?php

namespace App\Support\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\VehicleMake;
use App\Models\VehicleModel;

/**
 * One platform-owned landing page: a vehicle (make / model / year), a part type for a vehicle
 * ("2018 Honda Civic headlights"), a category or a brand. Pages are built from listings, never
 * written by sellers. See App\Services\Seo\LandingPages.
 */
final class Landing
{
    public const TYPES = [
        'make' => 'Make', 'model' => 'Model', 'year' => 'Model year',
        'model_category' => 'Parts for a model', 'year_category' => 'Parts for a model year',
        'category' => 'Category', 'brand' => 'Brand',
    ];

    public function __construct(
        public readonly string $type,
        public readonly ?VehicleMake $make = null,
        public readonly ?VehicleModel $model = null,
        public readonly ?int $year = null,
        public readonly ?Category $category = null,
        public readonly ?Brand $brand = null,
    ) {}

    public function path(): string
    {
        return match ($this->type) {
            'brand' => '/brands/'.$this->brand->slug,
            'category' => '/parts/'.$this->category->slug,
            default => '/parts/'.implode('/', array_filter([$this->make->slug, $this->model?->slug, $this->year, $this->category?->slug])),
        };
    }

    public function url(): string
    {
        return Seo::siteUrl().$this->path();
    }

    public function isVehicle(): bool
    {
        return $this->make !== null;
    }

    /** "2018 Honda Civic" */
    public function vehicle(): string
    {
        return trim(($this->year ? $this->year.' ' : '').$this->make?->name.' '.$this->model?->name);
    }

    /** The words this page should rank for, e.g. ["2018 Honda Civic", "Headlights"]. */
    public function focus(): array
    {
        return array_values(array_filter([
            $this->isVehicle() ? $this->vehicle() : null,
            $this->category?->name,
            $this->brand?->name,
        ]));
    }

    /** "2018 Honda Civic headlights", "Honda parts", "Yofer parts" */
    public function keyword(): string
    {
        $part = $this->category ? self::lowerName(self::partName($this->category->name)) : 'parts';

        return match ($this->type) {
            'brand' => $this->brand->name.' parts',
            'category' => self::partName($this->category->name),
            default => $this->vehicle().' '.$part,
        };
    }

    /** The next page up: where a visitor is sent if this one runs out of listings. */
    public function parent(): ?self
    {
        return match ($this->type) {
            'year_category' => new self('year', $this->make, $this->model, $this->year),
            'year', 'model_category' => new self('model', $this->make, $this->model),
            'model' => new self('make', $this->make),
            'category' => $this->category->parent ? new self('category', category: $this->category->parent) : null,
            default => null,
        };
    }

    /** A category name that reads as things you buy: "Headlights" stays, "Body & Exterior" → "Body & Exterior Parts". */
    public static function partName(string $name): string
    {
        return preg_match('/s$/i', trim($name)) ? $name : trim($name).' Parts';
    }

    /** "Headlights" stays readable in a sentence: "headlights", but "LED Lights" keeps its capitals. */
    public static function lowerName(string $name): string
    {
        return preg_replace_callback('/\b([A-Z])([a-z]+)\b/', fn ($m) => strtolower($m[0]), $name);
    }
}
