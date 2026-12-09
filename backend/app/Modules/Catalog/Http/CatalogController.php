<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Application\CatalogService;
use App\Shared\Domain\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CatalogController
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->listCategories()]);
    }

    public function products(Request $request): JsonResponse
    {
        return response()->json($this->catalog->listOrSearchProducts($request->query(), false));
    }

    public function search(Request $request): JsonResponse
    {
        return response()->json($this->catalog->listOrSearchProducts($request->query(), true));
    }

    public function show(string $slug): JsonResponse
    {
        return response()->json($this->catalog->getProductBySlug($slug));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json($this->catalog->createProduct($request->all()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json($this->catalog->updateProduct($id, $request->all()));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->catalog->deleteProduct($id);

        return response()->json(null, 204);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $file = $request->file('file');
        if ($file === null) {
            throw DomainException::validation('File field is required.');
        }

        return response()->json(
            $this->catalog->uploadMedia($file->getClientOriginalExtension(), (string) $file->get()),
            201
        );
    }
}
