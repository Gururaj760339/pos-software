<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Str;

class CategoryService
{
    public function create(array $data): Category
    {
        $category = Category::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
        ]);

        activity()->causedBy(auth()->user())->performedOn($category)->log('category_created');

        return $category;
    }

    public function update(Category $category, array $data): Category
    {
        if ($category->name !== $data['name']) {
            $category->slug = $this->uniqueSlug($data['name'], $category->id);
        }

        $category->name = $data['name'];
        $category->save();

        activity()->causedBy(auth()->user())->performedOn($category)->log('category_updated');

        return $category;
    }

    /**
     * Categories referenced by products are never hard-deleted — only a
     * category with no products at all may be removed (no history to protect).
     */
    public function delete(Category $category): void
    {
        $category->delete();

        activity()->causedBy(auth()->user())->performedOn($category)->log('category_deleted');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $suffix = 1;

        while (Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereNot('id', $ignoreId))->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
