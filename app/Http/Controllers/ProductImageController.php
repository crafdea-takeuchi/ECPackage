<?php

namespace App\Http\Controllers;

use App\Actions\Products\ProductSchedule;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImageController extends Controller
{
    public function show(Request $request, ProductImage $productImage, string $variant): StreamedResponse
    {
        $product = $productImage->product;
        $admin = $request->user()?->canAccessAdmin() && $request->user()->hasVerifiedEmail();
        $public = $product ? ProductSchedule::visible($product, false) : $productImage->group?->products()->publiclyVisible()->exists();
        abort_unless($admin || $public, 404);
        $disk = Storage::disk($productImage->disk);
        $path = $variant === 'thumbnail' ? $productImage->thumbnail_path : $productImage->path;
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $productImage->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
