@extends('layouts.admin')

@section('title')
    {{ $plan->exists ? 'Edit plan' : 'New plan' }}
@endsection

@section('content-header')
    <h1>{{ $plan->exists ? $plan->name : 'New plan' }}<small>{{ $plan->exists ? 'Edit this plan.' : 'A size users can buy with coins.' }}</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.plans') }}">Server Plans</a></li>
        <li class="active">{{ $plan->exists ? $plan->name : 'New' }}</li>
    </ol>
@endsection

@section('content')
@php
    $field = fn ($key) => old($key, $plan->{$key});
@endphp
<form action="{{ $plan->exists ? route('admin.plans.edit', $plan->id) : route('admin.plans.new') }}" method="POST">
    @if($plan->exists){{ method_field('PATCH') }}@endif
    <div class="row">
        <div class="col-md-6">
            <div class="box box-primary">
                <div class="box-header with-border"><h3 class="box-title">Plan</h3></div>
                <div class="box-body">
                    <div class="form-group">
                        <label for="name" class="control-label">Name</label>
                        <input type="text" id="name" name="name" value="{{ $field('name') }}" maxlength="40" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="description" class="control-label">Short description</label>
                        <input type="text" id="description" name="description" value="{{ $field('description') }}" maxlength="191" class="form-control">
                        <p class="text-muted small no-margin-bottom">Shown to users under the name.</p>
                    </div>
                    <div class="form-group">
                        <label for="price" class="control-label">Price (coins)</label>
                        <input type="number" id="price" name="price" value="{{ $field('price') }}" min="0" step="1" class="form-control" required>
                        <p class="text-muted small no-margin-bottom">One-time price, taken when the server is created. 0 makes it free.</p>
                    </div>
                    <div class="row">
                        <div class="col-xs-6">
                            <div class="form-group">
                                <label for="sort_order" class="control-label">Order</label>
                                <input type="number" id="sort_order" name="sort_order" value="{{ $field('sort_order') }}" min="0" step="1" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-xs-6">
                            <div class="form-group">
                                <label class="control-label">On sale</label>
                                <div class="checkbox no-margin-top">
                                    <label><input type="checkbox" name="enabled" value="1" {{ old('_token') ? (old('enabled') ? 'checked' : '') : ($plan->enabled ? 'checked' : '') }}> Users can buy this plan</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="box box-success">
                <div class="box-header with-border"><h3 class="box-title">Limits</h3></div>
                <div class="box-body">
                    <div class="row">
                        <div class="col-xs-6 form-group">
                            <label for="memory" class="control-label">Memory (MB)</label>
                            <input type="number" id="memory" name="memory" value="{{ $field('memory') }}" min="128" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="swap" class="control-label">Swap (MB)</label>
                            <input type="number" id="swap" name="swap" value="{{ $field('swap') }}" min="0" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="disk" class="control-label">Disk (MB)</label>
                            <input type="number" id="disk" name="disk" value="{{ $field('disk') }}" min="256" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="cpu" class="control-label">CPU (%)</label>
                            <input type="number" id="cpu" name="cpu" value="{{ $field('cpu') }}" min="10" step="1" class="form-control" required>
                            <p class="text-muted small no-margin-bottom">100 is one full core.</p>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="io" class="control-label">Block IO weight</label>
                            <input type="number" id="io" name="io" value="{{ $field('io') }}" min="10" max="1000" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="database_limit" class="control-label">Databases</label>
                            <input type="number" id="database_limit" name="database_limit" value="{{ $field('database_limit') }}" min="0" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="backup_limit" class="control-label">Backups</label>
                            <input type="number" id="backup_limit" name="backup_limit" value="{{ $field('backup_limit') }}" min="0" step="1" class="form-control" required>
                        </div>
                        <div class="col-xs-6 form-group">
                            <label for="allocation_limit" class="control-label">Extra ports</label>
                            <input type="number" id="allocation_limit" name="allocation_limit" value="{{ $field('allocation_limit') }}" min="0" step="1" class="form-control" required>
                        </div>
                    </div>
                    <p class="text-muted small no-margin-bottom">Limits cannot be zero or unlimited, so nobody can get unlimited resources for coins.</p>
                </div>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-xs-12">
            <div class="box box-footer">
                {!! csrf_field() !!}
                <button type="submit" class="btn btn-success pull-right">{{ $plan->exists ? 'Save plan' : 'Create plan' }}</button>
                @if($plan->exists)
                    <button type="submit" form="delete-plan" class="btn btn-danger pull-left" onclick="return confirm('Delete this plan? Servers already bought with it are not affected.');">Delete</button>
                @endif
                <a href="{{ route('admin.plans') }}" class="btn btn-default pull-left" style="margin-left: 8px;">Cancel</a>
            </div>
        </div>
    </div>
</form>
@if($plan->exists)
    <form id="delete-plan" action="{{ route('admin.plans.delete', $plan->id) }}" method="POST">
        {{ method_field('DELETE') }}{!! csrf_field() !!}
    </form>
@endif
@endsection
