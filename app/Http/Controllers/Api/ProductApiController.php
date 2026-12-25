<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;

class ProductApiController extends Controller
{
    public function index()
    {
        return ProductResource::collection(Product::paginate(3));
    }

    public function show($id)
    {
        return new ProductResource(Product::findOrFail($id));
    }
}
