{{-- In-browser tester for one endpoint. Expects $endpoint with resolved param 'value's. --}}
<x-andach-card>
    <x-slot:header>Try it</x-slot:header>

    <x-slot:body>
        <form id="api-tester" class="space-y-4" onsubmit="return false">
            @if ($endpoint['params'])
                <div class="grid grid-cols-1 gap-4">
                    @foreach ($endpoint['params'] as $param)
                        <label class="block text-sm">
                            <span class="font-mono">{{ $param['name'] }}</span>
                            @if ($param['required'])<span class="text-red-700">*</span>@endif
                            <input type="text"
                                   data-param
                                   data-name="{{ $param['name'] }}"
                                   data-in="{{ $param['in'] }}"
                                   value="{{ $param['value'] }}"
                                   placeholder="{{ $param['required'] ? 'required' : 'optional' }}"
                                   class="mt-1 border rounded px-3 py-2 w-full font-mono" />
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-slate-600">The default is a real value picked from the database.</p>
            @endif

            <p class="font-mono text-sm break-all" id="api-tester-url"></p>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" id="api-tester-send" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600">
                    Send request
                </button>
                <span id="api-tester-status" class="text-sm"></span>
            </div>

            <pre id="api-tester-output" style="display: none"
                 class="max-h-[60vh] overflow-auto rounded bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-100 whitespace-pre-wrap"></pre>
        </form>
    </x-slot:body>
</x-andach-card>

<script>
    (function () {
        const base = @json(rtrim(url('/'), '/'));
        const template = @json($endpoint['path']);

        const form = document.getElementById('api-tester');
        const urlEl = document.getElementById('api-tester-url');
        const statusEl = document.getElementById('api-tester-status');
        const out = document.getElementById('api-tester-output');

        function buildUrl() {
            let path = template;
            const query = new URLSearchParams();

            form.querySelectorAll('[data-param]').forEach((input) => {
                const value = input.value.trim();

                if (input.dataset.in === 'path') {
                    // Paths contain slashes that must stay as path separators.
                    const encoded = value.split('/').map(encodeURIComponent).join('/');
                    path = path.replace('{' + input.dataset.name + '}', encoded);
                } else if (value !== '') {
                    query.set(input.dataset.name, value);
                }
            });

            const qs = query.toString();

            return base + path + (qs ? '?' + qs : '');
        }

        function pretty(text) {
            try {
                return JSON.stringify(JSON.parse(text), null, 2);
            } catch (e) {
                return text;
            }
        }

        function setStatus(text, ok) {
            statusEl.textContent = text;
            statusEl.className = 'text-sm font-semibold ' + (ok === null ? '' : ok === 'choices' ? 'text-amber-600' : ok ? 'text-green-700' : 'text-red-700');
        }

        function show(text) {
            out.textContent = text;
            out.style.display = text ? '' : 'none';
        }

        async function send() {
            const url = buildUrl();
            urlEl.textContent = 'GET ' + url;
            setStatus('Sending...', null);
            show('');

            const started = performance.now();

            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                const body = await res.text();
                // 300 means "ambiguous, pick a candidate": not an error.
                setStatus(res.status + ' ' + res.statusText + ' · ' + Math.round(performance.now() - started) + ' ms', res.status === 300 ? 'choices' : res.ok);
                show(pretty(body) || '(empty response)');
            } catch (e) {
                setStatus('Request failed: ' + e.message, false);
            }
        }

        form.addEventListener('input', () => { urlEl.textContent = 'GET ' + buildUrl(); });
        document.getElementById('api-tester-send').addEventListener('click', send);
        form.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                send();
            }
        });

        urlEl.textContent = 'GET ' + buildUrl();
    })();
</script>
