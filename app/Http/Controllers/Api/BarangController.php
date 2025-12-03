<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BarangRequest;
use App\Models\Barang;
use Illuminate\Http\Request;

class BarangController extends Controller
{
    public function index()
    {
        $barang = Barang::all();
        return response()->json($barang);
    }

    public function store(BarangRequest $request)
    {
        $barang = Barang::create($request->validated());
        return response()->json($barang, 201);
    }

    public function show(Barang $barang)
    {
        return response()->json($barang);
    }

    public function update(BarangRequest $request, Barang $barang)
    {
        $barang->update($request->validated());
        return response()->json($barang);
    }

    public function destroy(Barang $barang)
    {
        $barang->delete();
        return response()->json(null, 204);
    }
}