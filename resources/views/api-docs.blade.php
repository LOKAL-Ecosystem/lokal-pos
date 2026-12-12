<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $spec['info']['title'] }} reference</title>
    <style>
        :root { --brand: #6F4E37; --accent: #C77B55; --paper: #FAFAF8; --ink: #292524; --line: #e7e0d6; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, sans-serif; color: var(--ink); background: var(--paper); }
        header { background: var(--brand); color: #fff; padding: 1.5rem; }
        header h1 { margin: 0 0 .25rem; font-size: 1.4rem; }
        header p { margin: 0; max-width: 60rem; opacity: .9; }
        main { max-width: 64rem; margin: 0 auto; padding: 1rem; }
        h2 { margin: 2rem 0 .5rem; font-size: 1.15rem; color: var(--brand); }
        details { border: 1px solid var(--line); border-radius: .5rem; background: #fff; margin: .4rem 0; }
        summary { cursor: pointer; padding: .55rem .75rem; display: flex; gap: .6rem; align-items: baseline; flex-wrap: wrap; }
        summary code { word-break: break-all; }
        .verb { font: 600 .75rem/1 ui-monospace, monospace; padding: .3rem .45rem; border-radius: .3rem; color: #fff; min-width: 3.6rem; text-align: center; }
        .get { background: #3f6b5c; } .post { background: var(--accent); } .put, .patch { background: #8a6d3b; } .delete { background: #9b3d3d; }
        .body { padding: 0 .75rem .75rem; }
        table { border-collapse: collapse; width: 100%; margin: .4rem 0; font-size: .9rem; }
        th, td { text-align: left; padding: .25rem .5rem; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { color: #6b625b; font-weight: 600; }
        .muted { color: #6b625b; }
    </style>
</head>
<body>
@php
    $fields = function (array $schema, string $prefix = '') use (&$fields): array {
        $rows = [];
        $required = $schema['required'] ?? [];
        foreach ($schema['properties'] ?? [] as $name => $child) {
            $type = $child['type'] ?? 'string';
            $type = is_array($type) ? implode(' | ', $type) : $type;
            $notes = array_filter([
                isset($child['enum']) ? 'one of: '.implode(', ', $child['enum']) : null,
                isset($child['format']) ? $child['format'] : null,
                isset($child['maxLength']) ? 'max '.$child['maxLength'].' chars' : null,
                isset($child['maximum']) ? 'max '.$child['maximum'] : null,
                isset($child['minimum']) ? 'min '.$child['minimum'] : null,
                isset($child['description']) ? $child['description'] : null,
            ]);
            $rows[] = ['name' => $prefix.$name, 'type' => $type, 'required' => in_array($name, $required, true), 'notes' => implode('; ', $notes)];
            if (isset($child['items']['properties'])) {
                $rows = array_merge($rows, $fields($child['items'], $prefix.$name.'[].'));
            } elseif (isset($child['properties'])) {
                $rows = array_merge($rows, $fields($child, $prefix.$name.'.'));
            }
        }
        return $rows;
    };
    $groups = [];
    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations as $verb => $operation) {
            $groups[$operation['tags'][0]][] = compact('path', 'verb', 'operation');
        }
    }
    ksort($groups);
@endphp
<header>
    <h1>{{ $spec['info']['title'] }} <span class="muted" style="color:#fff;opacity:.7">{{ $spec['info']['version'] }}</span></h1>
    <p>{{ $spec['info']['description'] }}</p>
    <p style="margin-top:.5rem"><a href="{{ route('docs.api.json') }}" style="color:#fff">openapi.json</a></p>
</header>
<main>
    @foreach ($groups as $tag => $entries)
        <h2>{{ $tag }}</h2>
        @foreach ($entries as $entry)
            @php($op = $entry['operation'])
            <details>
                <summary>
                    <span class="verb {{ $entry['verb'] }}">{{ strtoupper($entry['verb']) }}</span>
                    <code>{{ $entry['path'] }}</code>
                    <span class="muted">{{ $op['summary'] }}</span>
                </summary>
                <div class="body">
                    @if (! empty($op['parameters']))
                        <table><tr><th>Path parameter</th><th>Type</th></tr>
                            @foreach ($op['parameters'] as $parameter)
                                <tr><td><code>{{ $parameter['name'] }}</code></td><td>{{ $parameter['schema']['format'] ?? $parameter['schema']['type'] }}</td></tr>
                            @endforeach
                        </table>
                    @endif
                    @if (isset($op['requestBody']))
                        @php($rows = $fields($op['requestBody']['content']['application/json']['schema']))
                        @if ($rows === [])
                            <p class="muted">Takes a JSON body; its fields are checked in the request class.</p>
                        @else
                            <table><tr><th>Body field</th><th>Type</th><th>Required</th><th>Notes</th></tr>
                                @foreach ($rows as $row)
                                    <tr><td><code>{{ $row['name'] }}</code></td><td>{{ $row['type'] }}</td><td>{{ $row['required'] ? 'yes' : '' }}</td><td>{{ $row['notes'] }}</td></tr>
                                @endforeach
                            </table>
                        @endif
                    @endif
                    <p class="muted">Responses: {{ implode(', ', array_keys($op['responses'])) }}</p>
                </div>
            </details>
        @endforeach
    @endforeach
</main>
</body>
</html>
