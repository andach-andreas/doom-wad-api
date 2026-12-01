<nav class="mt-6">
    <div>
        <div>
            <h2 class="text-ui-primary text-lg font-bold select-none">Browse</h2>
        </div>
        <ul class="pl-4 text-ui-secondary">
            <li>
                <a href="{{ route('wad.index') }}" class="hover:opacity-75 ">Wads</a>
            </li>
        </ul>
    </div>
</nav>

<nav class="mt-6">
    <div>
        <div>
            <h2 class="text-ui-primary text-lg font-bold select-none">Endpoints</h2>
        </div>
        <ul class="pl-4 text-ui-secondary">
            <li>
                <a href="{{ route('endpoints') }}" class="hover:opacity-75 ">Overview</a>
            </li>
            @foreach (\App\Support\ApiDocs::endpoints() as $slug => $endpoint)
                <li>
                    <a href="{{ route('endpoints.show', $slug) }}" class="hover:opacity-75 ">{{ $endpoint['title'] }}</a>
                </li>
            @endforeach
            <li>
                <a href="{{ url('/docs/api') }}" class="hover:opacity-75 ">OpenAPI reference</a>
            </li>
            <li>
                <a href="{{ url('/docs/api.json') }}" class="hover:opacity-75 ">OpenAPI spec (JSON)</a>
            </li>
        </ul>
    </div>
</nav>

<nav class="mt-6">
    <div>
        <div>
            <h2 class="text-ui-primary text-lg font-bold select-none">Admin</h2>
        </div>
        <ul class="pl-4 text-ui-secondary">
            <li>
                <a href="{{ route('admin.commands.index') }}" class="hover:opacity-75 ">Commands</a>
            </li>
        </ul>
    </div>
</nav>
