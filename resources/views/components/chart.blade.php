<div class="bg-white p-6 rounded-lg shadow-md">
    <h3 class="text-lg font-medium text-gray-900 mb-4">{{ $title }}</h3>
    <div id="{{ $chartId }}"></div>
</div>

@push('scripts')
    <script>
        window.{{ $chartId }}Data = @json($chartData);
        window.{{ $chartId }}Categories = @json($chartCategories);
    </script>
@endpush