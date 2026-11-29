@extends('layouts.admin')

@section('title')
    Server Plans
@endsection

@section('content-header')
    <h1>Server Plans<small>What users can create for themselves, and what it costs.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Server Plans</li>
    </ol>
@endsection

@section('content')
@php
    $deployableEggs = $nests->flatMap->eggs->where('user_deployable', true)->count();
    $deployableNodes = $locations->flatMap->nodes->where('public', true)->count();
    $enabledPlans = $plans->where('enabled', true)->count();
@endphp

@if($enabledPlans === 0 || $deployableEggs === 0 || $deployableNodes === 0)
    <div class="alert alert-warning">
        <strong>Users cannot create servers yet.</strong> You still need:
        <ul class="no-margin-bottom">
            @if($enabledPlans === 0)<li>at least one <strong>enabled plan</strong> below,</li>@endif
            @if($deployableEggs === 0)<li>at least one <strong>egg</strong> ticked below,</li>@endif
            @if($deployableNodes === 0)<li>at least one <strong>node</strong> with "Allow Automatic Allocation" set to Yes (see Locations and nodes below).</li>@endif
        </ul>
    </div>
@endif

<div class="row">
    <div class="col-xs-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Plans</h3>
                <div class="box-tools">
                    <a href="{{ route('admin.plans.new') }}" class="btn btn-sm btn-primary">Create new plan</a>
                </div>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Memory</th>
                            <th>CPU</th>
                            <th>Disk</th>
                            <th>Databases</th>
                            <th>Backups</th>
                            <th class="text-right">Price</th>
                            <th class="text-center">Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($plans as $plan)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.plans.edit', $plan->id) }}"><strong>{{ $plan->name }}</strong></a>
                                    @if($plan->description)<br><small class="text-muted">{{ $plan->description }}</small>@endif
                                </td>
                                <td>{{ number_format($plan->memory) }} MB</td>
                                <td>{{ $plan->cpu }}%</td>
                                <td>{{ number_format($plan->disk) }} MB</td>
                                <td>{{ $plan->database_limit }}</td>
                                <td>{{ $plan->backup_limit }}</td>
                                <td class="text-right"><strong>{{ number_format($plan->price) }}</strong> coins</td>
                                <td class="text-center">
                                    @if($plan->enabled)<span class="label label-success">On sale</span>@else<span class="label label-default">Hidden</span>@endif
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('admin.plans.edit', $plan->id) }}" class="btn btn-xs btn-default">Edit</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted">No plans yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="box-footer">
                <small class="text-muted">Each account can own up to <strong>{{ $maxServers }}</strong> self-service servers (JOYTREE_MAX_SERVERS_PER_USER). Changing a plan never changes servers that already exist.</small>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <form action="{{ route('admin.plans.eggs') }}" method="POST">
            <div class="box box-success">
                <div class="box-header with-border">
                    <h3 class="box-title">Eggs users can pick</h3>
                </div>
                <div class="box-body">
                    @foreach($nests as $nest)
                        <p class="no-margin-bottom"><strong>{{ $nest->name }}</strong></p>
                        <div style="margin-bottom: 12px;">
                            @forelse($nest->eggs as $egg)
                                <div class="checkbox no-margin-top no-margin-bottom">
                                    <label>
                                        <input type="checkbox" name="eggs[]" value="{{ $egg->id }}" {{ $egg->user_deployable ? 'checked' : '' }}>
                                        {{ $egg->name }}
                                    </label>
                                </div>
                            @empty
                                <small class="text-muted">No eggs in this nest.</small>
                            @endforelse
                        </div>
                    @endforeach
                    <p class="text-muted small no-margin-bottom">Only tick eggs you are happy for anyone to run. Users can only change the startup variables an egg marks as user-editable.</p>
                </div>
                <div class="box-footer">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-success btn-sm pull-right">Save eggs</button>
                </div>
            </div>
        </form>
    </div>

    <div class="col-md-6">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">Locations and nodes</h3>
            </div>
            <div class="box-body">
                <p class="text-muted small">Users pick a <strong>location</strong>. The panel then places the server on a node there that has room and a free port. Only nodes with "Allow Automatic Allocation" set to Yes are used.</p>
                @forelse($locations as $location)
                    <p class="no-margin-bottom"><strong>{{ $location->short }}</strong> <small class="text-muted">{{ $location->long }}</small></p>
                    <ul class="list-unstyled" style="margin-bottom: 12px;">
                        @forelse($location->nodes as $node)
                            <li>
                                <a href="{{ route('admin.nodes.view.settings', $node->id) }}">{{ $node->name }}</a>
                                @if($node->public)<span class="label label-success">Users can land here</span>@else<span class="label label-default">Admin only</span>@endif
                            </li>
                        @empty
                            <li><small class="text-muted">No nodes in this location.</small></li>
                        @endforelse
                    </ul>
                @empty
                    <p class="text-muted">No locations yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
