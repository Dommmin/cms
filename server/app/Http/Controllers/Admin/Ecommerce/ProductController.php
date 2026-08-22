<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Data\AdminProductData;
use App\Enums\AdminExportTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\ImportProductsRequest;
use App\Http\Requests\Admin\Ecommerce\StoreProductRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductRequest;
use App\Imports\ProductsImport;
use App\Imports\ProductsImportPreview;
use App\Jobs\ProcessAdminExportJob;
use App\Models\AdminExport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CategoryAttributeSchema;
use App\Models\Product;
use App\Models\ProductFlag;
use App\Models\ProductType;
use App\Queries\Admin\ProductIndexQuery;
use App\Services\Admin\Ecommerce\ProductService;
use App\Services\MetafieldVisibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly MetafieldVisibilityService $metafieldVisibilityService,
    ) {}

    public function index(Request $request): Response
    {
        $productQuery = new ProductIndexQuery($request);
        $products = $productQuery->execute();

        return inertia('admin/ecommerce/products/index', [
            'products' => $products,
            'filters' => $request->only(['search', 'category_id', 'brand_id', 'is_active', 'is_featured']),
        ]);
    }

    public function create(): Response
    {
        return inertia('admin/ecommerce/products/create', [
            'categories' => $this->categoryFormOptions(),
            'types' => ProductType::all(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'flags' => ProductFlag::query()->active()->ordered()->get(),
            'metafield_definitions' => $this->metafieldVisibilityService->serializeDefinitions(Product::class),
            'metafields' => [],
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $metafields = $data['metafields'] ?? [];
        unset($data['metafields']);

        $product = $this->productService->createProduct($data);
        $product->syncMetafields($metafields);

        return to_route('admin.ecommerce.products.index')
            ->with('success', 'Product created successfully.');
    }

    public function edit(Product $product): Response
    {
        $product->load([
            'category',
            'categories',
            'images.media',
            'defaultVariant.priceHistory',
            'brand',
            'flags',
            'attributeValues.attribute.values',
            'attributeValues.selectedOption',
        ]);

        $priceHistory = $product->defaultVariant?->priceHistory
            ->map(fn ($ph): array => [
                'id' => $ph->id,
                'price' => $ph->price,
                'recorded_at' => $ph->recorded_at->toIsoString(),
            ])
            ->all() ?? [];

        return inertia('admin/ecommerce/products/edit', [
            'product' => array_merge(
                AdminProductData::fromModel($product)->toArray(),
                [
                    'metafields' => $this->metafieldVisibilityService->serializeMetafieldsForOwner($product),
                ],
            ),
            'categories' => $this->categoryFormOptions(),
            'types' => ProductType::all(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'flags' => ProductFlag::query()->active()->ordered()->get(),
            'price_history' => $priceHistory,
            'metafield_definitions' => $this->metafieldVisibilityService->serializeDefinitions(Product::class),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $metafields = $data['metafields'] ?? [];
        unset($data['metafields']);

        $updatedProduct = $this->productService->updateProduct($product, $data);
        $updatedProduct->syncMetafields($metafields);

        return back()->with('success', 'Product updated successfully.');
    }

    public function validateImport(ImportProductsRequest $request): JsonResponse
    {
        $preview = new ProductsImportPreview;
        Excel::import($preview, $request->file('file'));

        $rows = $preview->getRows();

        if ($rows->isEmpty()) {
            return response()->json([
                'valid' => false,
                'errors' => [],
                'preview' => [],
                'total_rows' => 0,
                'missing_headers' => [],
            ]);
        }

        $firstRow = $rows->first();
        $headers = is_array($firstRow) ? array_keys($firstRow) : $firstRow->keys()->all();
        $missingHeaders = $preview->validateHeaders($headers);

        if ($missingHeaders !== []) {
            return response()->json([
                'valid' => false,
                'errors' => [],
                'preview' => [],
                'total_rows' => 0,
                'missing_headers' => $missingHeaders,
            ]);
        }

        $importRules = (new ProductsImport)->rules();
        $validationErrors = [];

        foreach ($rows as $index => $row) {
            $rowArray = is_array($row) ? $row : $row->toArray();
            $rowNumber = $index + 2; // +2 because row 1 is the header

            $validator = Validator::make($rowArray, $importRules);

            if ($validator->fails()) {
                foreach ($validator->errors()->toArray() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validationErrors[] = [
                            'row' => $rowNumber,
                            'field' => $field,
                            'message' => $message,
                        ];
                    }
                }
            }
        }

        return response()->json([
            'valid' => $validationErrors === [],
            'errors' => $validationErrors,
            'preview' => $rows->map(fn ($row): array => is_array($row) ? $row : $row->toArray())->values()->all(),
            'total_rows' => $rows->count(),
            'missing_headers' => [],
        ]);
    }

    public function export(Request $request): RedirectResponse
    {
        $export = AdminExport::query()->create([
            'user_id' => $request->user()->id,
            'type' => AdminExportTypeEnum::Products,
            'filters' => $request->only(['search', 'is_active']),
            'file_name' => 'products-'.now()->format('Y-m-d-His').'.xlsx',
        ]);

        dispatch(new ProcessAdminExportJob($export));

        return back()->with('success', 'Eksport produktów został dodany do kolejki. Otrzymasz powiadomienie, gdy plik będzie gotowy do pobrania.');
    }

    public function import(ImportProductsRequest $request): RedirectResponse
    {
        Excel::import(new ProductsImport, $request->file('file'));

        return back()->with('success', 'Products imported successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->productService->deleteProduct($product);

        return back()->with('success', 'Product deleted successfully.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categoryFormOptions(): array
    {
        return Category::query()
            ->with([
                'parent',
                'attributeSchemas.attribute.values',
                'parent.attributeSchemas.attribute.values',
            ])
            ->orderBy('position')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'attribute_schema' => $this->serializeAttributeSchema($category),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeAttributeSchema(Category $category): array
    {
        return $category->resolvedAttributeSchemas()
            ->map(function (CategoryAttributeSchema $schema): array {
                $attribute = $schema->attribute;

                return [
                    'attribute_id' => $attribute->id,
                    'name' => $attribute->name,
                    'slug' => $attribute->slug,
                    'type' => $attribute->type->value,
                    'unit' => $attribute->unit,
                    'is_required' => (bool) $schema->is_required,
                    'position' => $schema->position,
                    'is_inherited' => (bool) $schema->getAttribute('is_inherited'),
                    'options' => $attribute->values->map(fn ($value): array => [
                        'id' => $value->id,
                        'value' => $value->value,
                        'slug' => $value->slug,
                        'color_hex' => $value->color_hex,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
