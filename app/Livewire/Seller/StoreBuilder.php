<?php

namespace App\Livewire\Seller;

use App\Models\Product;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.seller')]
class StoreBuilder extends Component
{
    use WithFileUploads;

    #[Validate('required|regex:/^#[0-9A-Fa-f]{6}$/')]
    public string $accent = '#E51B2B';

    #[Validate('nullable|string|max:80')]
    public string $heroHeadline = '';

    #[Validate('nullable|string|max:180')]
    public string $heroSubtext = '';

    #[Validate('nullable|string|max:2000')]
    public string $about = '';

    /** Most listings a store can spotlight; the store page shows them in this order. */
    public const MAX_FEATURED = 12;

    /** @var array<int, int> picked listing ids, in display order */
    public array $featured = [];

    public string $featuredSearch = '';

    /** @var array<int, array{heading:string, body:string}> */
    public array $sections = [];

    public $banner;

    public $logo;

    public function mount(): void
    {
        $profile = auth()->user()->sellerProfile;
        $theme = $profile->theme ?? [];

        $this->accent = $theme['accent'] ?? '#E51B2B';
        $this->heroHeadline = $theme['hero_headline'] ?? '';
        $this->heroSubtext = $theme['hero_subtext'] ?? '';
        $this->about = $theme['about'] ?? ($profile->bio ?? '');
        $this->sections = $theme['sections'] ?? [];
        $this->featured = array_values(array_map('intval', $profile->featured_product_ids ?? []));
    }

    public function addFeatured(int $id): void
    {
        if (in_array($id, $this->featured, true) || count($this->featured) >= self::MAX_FEATURED) {
            return;
        }
        if (Product::where('seller_id', auth()->id())->where('status', 'active')->whereKey($id)->exists()) {
            $this->featured[] = $id;
            $this->featuredSearch = '';
        }
    }

    public function removeFeatured(int $id): void
    {
        $this->featured = array_values(array_filter($this->featured, fn ($f) => (int) $f !== $id));
    }

    /** Move a pick one place up (-1) or down (+1). */
    public function moveFeatured(int $id, int $direction): void
    {
        $i = array_search($id, $this->featured, true);
        $j = $i === false ? false : $i + ($direction < 0 ? -1 : 1);
        if ($i === false || ! isset($this->featured[$j])) {
            return;
        }
        [$this->featured[$i], $this->featured[$j]] = [$this->featured[$j], $this->featured[$i]];
    }

    public function addSection(): void
    {
        $this->sections[] = ['heading' => '', 'body' => ''];
    }

    public function removeSection(int $i): void
    {
        unset($this->sections[$i]);
        $this->sections = array_values($this->sections);
    }

    public function save(): void
    {
        $this->validate();
        $this->validate([
            'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:min_width=100,min_height=100',
            'banner' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144',
        ], [
            'logo.dimensions' => 'The logo should be at least 100 × 100 pixels.',
            'logo.max' => 'The logo must be 2 MB or smaller.',
        ]);

        $profile = auth()->user()->sellerProfile;
        $disk = \Illuminate\Support\Facades\Storage::disk('public');

        $bannerPath = $profile->banner_path;
        if ($this->banner) {
            $bannerPath = $this->banner->store('store-banners/'.auth()->id(), 'public');
            if ($profile->banner_path && $profile->banner_path !== $bannerPath) {
                $disk->delete($profile->banner_path);
            }
        }

        $logoPath = $profile->logo_path;
        if ($this->logo) {
            $logoPath = $this->logo->store('store-logos/'.auth()->id(), 'public');
            if ($profile->logo_path && $profile->logo_path !== $logoPath) {
                $disk->delete($profile->logo_path);
            }
        }

        $owned = Product::where('seller_id', auth()->id())->whereIn('id', $this->featured)->pluck('id')->map(fn ($id) => (int) $id)->all();
        // Keep the seller's chosen order.
        $ownedFeatured = array_slice(array_values(array_filter(array_map('intval', $this->featured), fn ($id) => in_array($id, $owned, true))), 0, self::MAX_FEATURED);

        $profile->update([
            'banner_path' => $bannerPath,
            'logo_path' => $logoPath,
            'featured_product_ids' => $ownedFeatured,
            'theme' => [
                'accent' => $this->accent,
                'hero_headline' => $this->heroHeadline ?: null,
                'hero_subtext' => $this->heroSubtext ?: null,
                'about' => $this->about ?: null,
                'sections' => collect($this->sections)
                    ->filter(fn ($s) => filled($s['heading'] ?? null) || filled($s['body'] ?? null))
                    ->values()->all(),
            ],
        ]);

        $this->banner = null;
        $this->logo = null;
        $this->dispatch('toast', message: 'Storefront updated');
    }

    public function removeLogo(): void
    {
        $profile = auth()->user()->sellerProfile;
        if ($profile->logo_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($profile->logo_path);
            $profile->update(['logo_path' => null]);
        }
        $this->logo = null;
        $this->dispatch('toast', message: 'Logo removed');
    }

    public function render()
    {
        return view('livewire.seller.store-builder', [
            'profile' => auth()->user()->sellerProfile,
            'picked' => $this->pickedProducts(),
            'results' => $this->searchResults(),
        ]);
    }

    /** The picked listings, in the seller's order (drafts or deleted ones are flagged, not hidden). */
    private function pickedProducts()
    {
        if (! $this->featured) {
            return collect();
        }
        $rows = Product::withTrashed()->where('seller_id', auth()->id())->whereIn('id', $this->featured)
            ->with('media')->get(['id', 'title', 'sku', 'price', 'status', 'deleted_at', 'source_product_id'])->keyBy('id');

        return collect($this->featured)->map(fn ($id) => $rows->get((int) $id))->filter()->values();
    }

    private function searchResults()
    {
        $q = trim($this->featuredSearch);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';

        return Product::where('seller_id', auth()->id())->where('status', 'active')
            ->whereNotIn('id', $this->featured ?: [0])
            ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('sku', 'like', $like))
            ->with('media')->orderBy('title')->limit(8)->get(['id', 'title', 'sku', 'price', 'source_product_id']);
    }
}
