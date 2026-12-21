<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ItemTemplateAttributeRequest;
use App\Http\Resources\Api\V1\ItemTemplateAttributeResource;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateAttribute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ItemTemplateAttributeController extends Controller
{
    /** List the spec fields of an item template */
    public function index(ItemTemplate $itemTemplate): AnonymousResourceCollection
    {
        Gate::authorize('view', $itemTemplate);

        return ItemTemplateAttributeResource::collection($itemTemplate->attributeFields()->with('unit')->get());
    }

    /** Add a spec field to an item template */
    public function store(ItemTemplateAttributeRequest $request, ItemTemplate $itemTemplate): JsonResponse
    {
        $data = $request->validated() + ['sort' => ($itemTemplate->attributeFields()->max('sort') ?? 0) + 10];
        $field = $itemTemplate->attributeFields()->create($data);

        return (new ItemTemplateAttributeResource($field->load('unit')))->response()->setStatusCode(201);
    }

    /** Update a spec field (values already on items stay as they are) */
    public function update(ItemTemplateAttributeRequest $request, ItemTemplateAttribute $attribute): ItemTemplateAttributeResource
    {
        $attribute->update($request->validated());

        return new ItemTemplateAttributeResource($attribute->load('unit'));
    }

    /** Remove a spec field */
    public function destroy(ItemTemplateAttribute $attribute): Response
    {
        Gate::authorize('update', $attribute->template);
        $attribute->delete();

        return response()->noContent();
    }
}
