@if ($errors->any())
    <div class="mb-6 rounded-lg bg-red-100 text-red-800 px-4 py-3 text-sm">
        <ul class="list-disc list-inside">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
