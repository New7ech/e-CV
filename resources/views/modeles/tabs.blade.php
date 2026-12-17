<nav class="mb-6 flex flex-wrap gap-2">
    @foreach ($types as $key => $label)
        <a href="{{ $url($key) }}"
           class="px-4 py-2 rounded-full font-semibold {{ $key === $type ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-200' }}">{{ $label }}</a>
    @endforeach
</nav>
