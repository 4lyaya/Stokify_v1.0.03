<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class CategoryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_inventory')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Category::with(['parent', 'creator', 'updater'])
            ->withItemsCount()
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $categories = $query->paginate(20);

        return view('categories.index', compact('categories'));
    }

    public function create()
    {
        $parentCategories = Category::active()->root()->orderBy('name')->get();

        return view('categories.create', compact('parentCategories'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
            'status' => 'required|in:active,inactive',
            'sort_order' => 'nullable|integer',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $request->only(['name', 'description', 'parent_id', 'status', 'sort_order']);

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('categories', 'public');
            $data['image'] = basename($imagePath);
        }

        $category = Category::create($data);

        return redirect()->route('categories.show', $category)
            ->with('success', 'Kategori berhasil ditambahkan');
    }

    public function show(Category $category)
    {
        $category->load(['parent', 'children', 'creator', 'updater']);

        return view('categories.show', compact('category'));
    }

    public function edit(Category $category)
    {
        $parentCategories = Category::active()
            ->where('id', '!=', $category->id)
            ->root()
            ->orderBy('name')
            ->get();

        return view('categories.edit', compact('category', 'parentCategories'));
    }

    public function update(Request $request, Category $category)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
            'status' => 'required|in:active,inactive',
            'sort_order' => 'nullable|integer',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $request->only(['name', 'description', 'parent_id', 'status', 'sort_order']);

        if ($request->hasFile('image')) {
            // Delete old image
            if ($category->image && Storage::disk('public')->exists('categories/' . $category->image)) {
                Storage::disk('public')->delete('categories/' . $category->image);
            }

            $imagePath = $request->file('image')->store('categories', 'public');
            $data['image'] = basename($imagePath);
        }

        $category->update($data);

        return redirect()->route('categories.show', $category)
            ->with('success', 'Kategori berhasil diperbarui');
    }

    public function destroy(Category $category)
    {
        // Check if category can be deleted
        $validation = $category->canBeDeleted();

        if (!$validation['can_delete']) {
            return back()->with('error', implode(' ', $validation['errors']));
        }

        // Delete image if exists
        if ($category->image && Storage::disk('public')->exists('categories/' . $category->image)) {
            Storage::disk('public')->delete('categories/' . $category->image);
        }

        $category->delete();

        return redirect()->route('categories.index')
            ->with('success', 'Kategori berhasil dihapus');
    }

    public function tree()
    {
        $tree = Category::getTree();

        return view('categories.tree', compact('tree'));
    }

    public function getSelectOptions()
    {
        $options = Category::getSelectOptions();

        return response()->json($options);
    }

    public function statistics()
    {
        $statistics = Category::getStatistics();

        return response()->json($statistics);
    }
}
