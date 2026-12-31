@extends('layouts.admin')

@section('page-title', 'Admin: Failed Job #'.$job->id)

@section('admin_content')
    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span>{{ $job->display_name ?: 'N/A' }}</span>
            <div class="d-inline-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.queue.index', ['failed_page' => 1]) }}">Back</a>

                {!! form()->action('post',
                    ['admin.queue.retry', $job->uuid],
                    'Retry',
                    ['class' => 'btn btn-sm btn-outline-primary']
                ) !!}

                {!! form()->confirm('Are you sure you want to delete failed job #'.$job->id.'?', 'app.confirmation')
                    ->action('delete',
                    ['admin.queue.destroy', $job->id],
                    'Delete',
                    ['class' => 'btn btn-sm btn-outline-danger']
                ) !!}
            </div>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">UUID</dt>
                <dd class="col-sm-9">{{ $job->uuid }}</dd>
                <dt class="col-sm-3">Connection</dt>
                <dd class="col-sm-9">{{ $job->connection }}</dd>
                <dt class="col-sm-3">Queue</dt>
                <dd class="col-sm-9">{{ $job->queue }}</dd>
                <dt class="col-sm-3">Failed at</dt>
                <dd class="col-sm-9 mb-0">{{ $job->failed_at }}</dd>
            </dl>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header">Exception</div>
        <div class="card-body">
            <pre class="mb-0" v-pre>{{ $job->exception }}</pre>
        </div>
    </div>
@stop
