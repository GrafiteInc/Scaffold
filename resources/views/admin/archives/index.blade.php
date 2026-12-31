@extends('layouts.admin')

@section('page-title', 'Admin: Archives')

@section('admin_content')
    @if ($archives->isEmpty())
        <div class="card shadow-sm text-center">
            <div class="card-body">
                <span>No archives yet. <code>php artisan archive:run</code> creates them.</span>
            </div>
        </div>
    @else
        <div class="card shadow-sm">
            <div class="card-header">
                <h4 class="m-0">Archives</h4>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-borderless align-middle m-0 p-0">
                    <thead>
                        <tr>
                            <th>Archive</th>
                            <th>Model</th>
                            <th>Records</th>
                            <th>Exported</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($archives as $archive)
                            <tr v-pre>
                                <td>
                                    {{ $archive['file'] }}
                                    @unless ($archive['encrypted'])
                                        <span class="badge bg-warning">Not encrypted</span>
                                    @endunless
                                </td>
                                @if ($archive['error'])
                                    <td colspan="3" class="text-body-secondary">{{ $archive['error'] }}</td>
                                    <td></td>
                                @else
                                    <td>{{ class_basename($archive['model']) }}</td>
                                    <td>{{ number_format($archive['record_count']) }}</td>
                                    <td title="{{ $archive['exported_at'] }}">{{ $archive['exported_at']->diffForHumans() }}</td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.archives.show', $archive['file']) }}">View</a>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                {{ $archives }}
            </div>
        </div>
    @endif
@stop
