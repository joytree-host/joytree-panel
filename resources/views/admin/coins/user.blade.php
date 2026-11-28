@extends('layouts.admin')

@section('title')
    Coins: {{ $user->username }}
@endsection

@section('content-header')
    <h1>{{ $user->username }}<small>Coin history</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.coins') }}">Coins</a></li>
        <li class="active">{{ $user->username }}</li>
    </ol>
@endsection

@section('content')
<div class="row">
    <div class="col-xs-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">Balance: <strong>{{ number_format($user->coins) }}</strong> coins</h3>
                <div class="box-tools">
                    <a href="{{ route('admin.coins') }}" class="btn btn-sm btn-default">Back to all balances</a>
                </div>
            </div>
            <div class="box-body table-responsive no-padding">
                @include('admin.coins._transactions', ['transactions' => $transactions])
            </div>
            @if($transactions->hasPages())
                <div class="box-footer with-border">
                    <div class="col-md-12 text-center">{!! $transactions->render() !!}</div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
