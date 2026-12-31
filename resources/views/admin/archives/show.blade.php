@extends('layouts.admin')

@section('page-title', 'Admin: Archive')

@section('admin_content')
    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span>{{ $archive['file'] }}</span>
            <div class="d-inline-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.archives.index') }}">Back</a>
                @permission('archives.restore')
                    @unless ($archive['restore_problem'])
                        {!! form()->confirm('Put back the records that are missing from the database? Existing ones are left as they are.', 'app.confirmation')
                            ->action('post', ['admin.archives.restore', $archive['file']], 'Restore', ['class' => 'btn btn-sm btn-primary']) !!}
                    @endunless
                @endpermission
            </div>
        </div>
        <div class="card-body">
            @if ($archive['restore_problem'])
                <div class="alert alert-warning">This archive can't be restored. {{ $archive['restore_problem'] }}</div>
            @endif
            <dl class="row mb-0" v-pre>
                <dt class="col-sm-3">Model</dt>
                <dd class="col-sm-9">{{ $archive['model'] }}</dd>
                <dt class="col-sm-3">Records</dt>
                <dd class="col-sm-9">{{ number_format($archive['record_count']) }}</dd>
                <dt class="col-sm-3">Exported</dt>
                <dd class="col-sm-9">{{ $archive['exported_at'] }}</dd>
                <dt class="col-sm-3">Encrypted</dt>
                <dd class="col-sm-9">{{ $archive['encrypted'] ? 'Yes' : 'No' }}</dd>
                @foreach ($archive['filters'] as $filter => $value)
                    <dt class="col-sm-3 text-capitalize">{{ $filter }}</dt>
                    <dd class="col-sm-9">{{ implode(', ', (array) $value) }}</dd>
                @endforeach
            </dl>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header">Records</div>
        <div class="card-body">
            @forelse ($records as $record)
                <details class="border-bottom py-2" v-pre>
                    <summary>
                        #{{ $record['id'] ?? $records->firstItem() + $loop->index }}
                        <span class="text-body-secondary">{{ $record['created_at'] ?? '' }}</span>
                    </summary>
                    <pre class="mt-2 mb-0">{{ json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            @empty
                <p class="mb-0">No records on this page.</p>
            @endforelse

            <div class="mt-3">
                {{ $records }}
            </div>
        </div>
    </div>
@stop
