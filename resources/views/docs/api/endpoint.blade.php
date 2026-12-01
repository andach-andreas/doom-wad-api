@extends('template')

@section('title', 'API Docs - ' . $endpoint['title'])

@section('content')
    <p class="mb-4 text-sm"><a href="{{ route('endpoints') }}" class="underline">API docs</a> › {{ $endpoint['title'] }}</p>

    <x-andach-card>
        <x-slot:header>{{ $endpoint['title'] }}</x-slot:header>

        <x-slot:body>
            <p class="font-mono">
                <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold bg-green-100 text-green-800">{{ $endpoint['method'] }}</span>
                {{ $endpoint['path'] }}
            </p>

            {{-- Descriptions are trusted HTML from App\Support\ApiDocs. --}}
            @foreach ($endpoint['description'] as $paragraph)
                <div class="mt-4">{!! $paragraph !!}</div>
            @endforeach
        </x-slot:body>
    </x-andach-card>

    @if ($endpoint['params'])
        <x-andach-card>
            <x-slot:header>Parameters</x-slot:header>

            <x-slot:body>
                <x-andach-table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>In</th>
                            <th>Required</th>
                            <th>Description</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($endpoint['params'] as $param)
                        <tr class="border-t">
                            <td class="font-mono">{{ $param['name'] }}</td>
                            <td>{{ $param['in'] }}</td>
                            <td>{{ $param['required'] ? 'yes' : 'no' }}</td>
                            <td>{!! $param['description'] !!}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-andach-table>
            </x-slot:body>
        </x-andach-card>
    @endif

    <x-andach-card>
        <x-slot:header>Responses</x-slot:header>

        <x-slot:body>
            <x-andach-table>
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Meaning</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($endpoint['responses'] as [$status, $meaning])
                    <tr class="border-t">
                        <td class="font-mono">{{ $status }}</td>
                        <td>{!! $meaning !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </x-andach-table>
        </x-slot:body>
    </x-andach-card>

    @include('docs.api._tester', ['endpoint' => $endpoint])
@endsection
