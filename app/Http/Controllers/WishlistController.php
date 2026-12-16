<?php

namespace App\Http\Controllers;

use App\Models\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index()
    {
        // Only products still on sale — a hidden draft's name and price stay private.
        $items = auth()->user()->wishlists()
            ->whereHas('product', fn ($q) => $q->visible()->approved())
            ->with('product.images', 'product.category')
            ->latest()
            ->get();

        return view('pages.wishlist', compact('items'));
    }

    public function toggle(Request $request): JsonResponse
    {
        $request->validate(['product_id' => 'required|integer|exists:products,id']);

        // Only a published product can be added (QA 16.12.2026: hidden or unapproved ids were
        // accepted, so a buyer could read sellers' drafts on the wishlist page). Removing
        // stays possible for anything already saved.
        $published = \App\Models\Product::query()->visible()->approved()->whereKey((int) $request->product_id)->exists();

        $existing = Wishlist::where('user_id', auth()->id())
            ->where('product_id', $request->product_id)
            ->first();

        if ($existing) {
            $existing->delete();
            return response()->json(['added' => false, 'count' => auth()->user()->wishlists()->count()]);
        }

        if (! $published) {
            return response()->json(['added' => false, 'count' => auth()->user()->wishlists()->count()], 422);
        }

        Wishlist::create(['user_id' => auth()->id(), 'product_id' => (int) $request->product_id]);
        return response()->json(['added' => true, 'count' => auth()->user()->wishlists()->count()]);
    }
}
