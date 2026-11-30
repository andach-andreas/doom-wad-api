@extends('template')

@section('title', $run->label())

@section('content')
    @if (session('status'))
        <div class="mb-6 rounded border border-amber-300 bg-amber-50 p-4 text-amber-800">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded border border-red-300 bg-red-50 p-4 text-red-800">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if ($run->isActive())
        <div id="run-actions" class="mb-6 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.commands.cancel', $run) }}" id="stop-form"
                  @if ($run->status === 'cancelling') style="display: none" @endif
                  onsubmit="return confirm('Stop this run?')">
                @csrf
                <button type="submit" class="rounded bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-500">
                    Stop
                </button>
            </form>
            <form method="POST" action="{{ route('admin.commands.kill', $run) }}" id="kill-form"
                  @if ($run->status !== 'cancelling') style="display: none" @endif
                  onsubmit="return confirm('Force kill the queue worker process? Forge will restart it, but anything it was doing is lost.')">
                @csrf
                <button type="submit" class="rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-600">
                    Force kill
                </button>
            </form>
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center gap-4 text-sm">
        <span class="font-mono">php artisan {{ $run->commandLine() }}</span>
        <span id="run-status">@include('admin.commands._status', ['status' => $run->status])</span>
        <span>Duration: <span id="run-duration">{{ $run->duration() ?? '—' }}</span></span>
        <span>Exit code: <span id="run-exit-code">{{ $run->exit_code ?? '—' }}</span></span>
        <a href="{{ route('admin.commands.index') }}" class="underline">Back to commands</a>
    </div>

    <div class="mb-4 font-mono text-xs text-slate-600">
        Worker: <span id="run-worker">{{ $run->worker ?? 'not recorded' }}</span>
        · Website: {{ \App\Models\CommandRun::codeIdentity() }}
        · Output: <span id="run-bytes">{{ strlen($run->output ?? '') }}</span> bytes,
        saved <span id="run-saved">{{ $run->updated_at?->diffForHumans() ?? '—' }}</span>
    </div>

    <div id="run-warning" class="mb-4 rounded border border-red-300 bg-red-50 p-4 text-sm text-red-800"
         @unless ($run->workerIsStale()) style="display: none" @endunless>
        @if ($run->workerIsStale())
            This run was picked up by a queue worker running different code from the website. Restart the queue worker in Forge so it loads the latest release.
        @endif
    </div>

    <label class="mb-2 flex items-center gap-2 text-sm">
        <input type="checkbox" id="follow" checked> Follow output
    </label>

    <pre id="run-output"
         class="h-[60vh] overflow-auto rounded bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-100 whitespace-pre-wrap">{{ $run->output ?: 'Waiting for the queue worker to pick this up...' }}</pre>

    @if ($run->isActive())
        <script>
            (function () {
                const url = @json(route('admin.commands.output', $run));
                const out = document.getElementById('run-output');
                const follow = document.getElementById('follow');
                const statusClasses = {
                    queued: 'bg-slate-200 text-slate-700',
                    running: 'bg-blue-100 text-blue-800',
                    done: 'bg-green-100 text-green-800',
                    failed: 'bg-red-100 text-red-800',
                    cancelling: 'bg-amber-100 text-amber-800',
                    cancelled: 'bg-amber-100 text-amber-800',
                };
                const activeStatuses = ['queued', 'running', 'cancelling'];

                const warning = document.getElementById('run-warning');

                if (follow.checked) out.scrollTop = out.scrollHeight;

                function warn(message) {
                    warning.textContent = message || '';
                    warning.style.display = message ? '' : 'none';
                }

                function ago(seconds) {
                    if (seconds === null || seconds === undefined) return '—';
                    if (seconds < 60) return seconds + 's ago';
                    return Math.floor(seconds / 60) + 'm ' + (seconds % 60) + 's ago';
                }

                // Explain the usual reasons for a silent run instead of leaving it blank.
                function diagnose(data) {
                    if (data.worker_is_stale) {
                        return 'This run was picked up by a queue worker running different code (' + data.worker + ') from the website. '
                            + 'Restart the queue worker in Forge (or run php artisan queue:restart) so it loads the latest release.';
                    }
                    if (data.status === 'queued' && data.saved_seconds_ago > 30) {
                        return 'No queue worker has picked this up after ' + ago(data.saved_seconds_ago).replace(' ago', '') + '. '
                            + 'Check the worker is running in Forge on the "database" connection, or that it isn't busy with another run.';
                    }
                    if (data.status !== 'queued' && !data.worker) {
                        return 'The worker did not record which release it is running, so it is on code from before the latest deploy. '
                            + 'Restart the queue worker in Forge.';
                    }
                    if (data.status === 'running' && data.saved_seconds_ago > 120) {
                        return 'No output saved for ' + ago(data.saved_seconds_ago).replace(' ago', '') + '. Either the command is in a slow step, '
                            + 'or the worker cannot write to the database (check storage/logs/laravel.log and the worker log in Forge).';
                    }
                    return '';
                }

                async function poll() {
                    try {
                        const res = await fetch(url, { headers: { Accept: 'application/json' } });

                        if (!res.ok) {
                            throw new Error('HTTP ' + res.status + ' ' + res.statusText);
                        }

                        let data;
                        try {
                            data = await res.json();
                        } catch (e) {
                            throw new Error('the response was not JSON (redirected to ' + res.url + '?)');
                        }

                        warn(diagnose(data));
                        document.getElementById('run-worker').textContent = data.worker || 'not recorded';
                        document.getElementById('run-bytes').textContent = data.output_bytes;
                        document.getElementById('run-saved').textContent = ago(data.saved_seconds_ago);

                        if (data.output) out.textContent = data.output;
                        if (follow.checked) out.scrollTop = out.scrollHeight;

                        const badge = document.querySelector('#run-status [data-status-badge]');
                        badge.textContent = data.status;
                        badge.className = 'inline-block rounded-full px-2 py-0.5 text-xs font-semibold ' + (statusClasses[data.status] || '');
                        document.getElementById('run-duration').textContent = data.duration ?? '—';
                        document.getElementById('run-exit-code').textContent = data.exit_code ?? '—';

                        // Stop -> Force kill once a stop has been requested; hide both when finished.
                        const actions = document.getElementById('run-actions');
                        if (actions) {
                            actions.style.display = activeStatuses.includes(data.status) ? '' : 'none';
                            document.getElementById('stop-form').style.display = data.status === 'cancelling' ? 'none' : '';
                            document.getElementById('kill-form').style.display = data.status === 'cancelling' ? '' : 'none';
                        }

                        if (activeStatuses.includes(data.status)) {
                            setTimeout(poll, 2000);
                        }
                    } catch (e) {
                        warn('Could not fetch progress from ' + url + ': ' + e.message + '. Retrying...');
                        setTimeout(poll, 5000);
                    }
                }

                poll();
            })();
        </script>
    @endif
@endsection
