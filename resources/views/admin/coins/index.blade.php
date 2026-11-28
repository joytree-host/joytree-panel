@extends('layouts.admin')

@section('title')
    Coins
@endsection

@section('content-header')
    <h1>Coins<small>Balances, adjustments and the coin ledger.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Coins</li>
    </ol>
@endsection

@section('content')
<div class="row">
    <div class="col-sm-4">
        <div class="info-box">
            <span class="info-box-icon bg-green"><i class="fa fa-circle"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Coins in circulation</span>
                <span class="info-box-number">{{ number_format($totalCoins) }}</span>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="info-box">
            <span class="info-box-icon bg-blue"><i class="fa fa-users"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Accounts</span>
                <span class="info-box-number">{{ number_format($accountCount) }}</span>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="info-box">
            <span class="info-box-icon bg-yellow"><i class="fa fa-gift"></i></span>
            <div class="info-box-content">
                <span class="info-box-text">Signup bonus</span>
                <span class="info-box-number">{{ number_format($startingCoins) }} coins</span>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title">Adjust a balance</h3>
            </div>
            <form action="{{ route('admin.coins.adjust') }}" method="POST">
                <div class="box-body">
                    <div class="form-group">
                        <label for="adjust-user" class="control-label">Account</label>
                        <input type="text" id="adjust-user" name="user" value="{{ old('user') }}" class="form-control" placeholder="username, email or ID" required autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label class="control-label">Action</label>
                        <div>
                            <label class="radio-inline"><input type="radio" name="direction" value="add" {{ old('direction', 'add') === 'add' ? 'checked' : '' }}> Add coins</label>
                            <label class="radio-inline"><input type="radio" name="direction" value="remove" {{ old('direction') === 'remove' ? 'checked' : '' }}> Remove coins</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="adjust-amount" class="control-label">Amount</label>
                        <input type="number" id="adjust-amount" name="amount" value="{{ old('amount') }}" min="1" max="{{ config('joytree_coins.max_adjustment') }}" step="1" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="adjust-reason" class="control-label">Reason</label>
                        <input type="text" id="adjust-reason" name="reason" value="{{ old('reason') }}" maxlength="191" class="form-control" placeholder="Shown in the ledger" required>
                        <p class="text-muted small no-margin-bottom">Every change is written to the ledger with your name.</p>
                    </div>
                </div>
                <div class="box-footer">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-success btn-sm pull-right">Apply</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Balances</h3>
                <div class="box-tools">
                    <form action="{{ route('admin.coins') }}" method="GET">
                        <div class="input-group input-group-sm">
                            <input type="text" name="search" class="form-control pull-right" value="{{ $search }}" placeholder="Search username or email">
                            <div class="input-group-btn">
                                <button type="submit" class="btn btn-default"><i class="fa fa-search"></i></button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            <div class="box-body table-responsive no-padding">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th class="text-right">Coins</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr>
                                <td><code>{{ $user->id }}</code></td>
                                <td><a href="{{ route('admin.users.view', $user->id) }}">{{ $user->username }}</a> @if($user->root_admin)<i class="fa fa-star text-yellow"></i>@endif</td>
                                <td>
                                    @if($user->hasPlaceholderEmail())
                                        <span class="text-muted">no email (username signup)</span>
                                    @else
                                        {{ $user->email }}
                                    @endif
                                </td>
                                <td class="text-right"><strong>{{ number_format($user->coins) }}</strong></td>
                                <td class="text-right">
                                    <a href="#" class="btn btn-xs btn-default js-adjust" data-user="{{ $user->username }}">Adjust</a>
                                    <a href="{{ route('admin.coins.user', $user->id) }}" class="btn btn-xs btn-default">History</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">No accounts match.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())
                <div class="box-footer with-border">
                    <div class="col-md-12 text-center">{!! $users->render() !!}</div>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="row">
    <div class="col-xs-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">Recent transactions</h3>
            </div>
            <div class="box-body table-responsive no-padding">
                @include('admin.coins._transactions', ['transactions' => $recent, 'showUser' => true])
            </div>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
        // "Adjust" on a row fills the form above with that account.
        $('.js-adjust').on('click', function (event) {
            event.preventDefault();
            $('#adjust-user').val($(this).data('user'));
            $('#adjust-amount').focus();
            $('html, body').animate({ scrollTop: 0 }, 150);
        });
    </script>
@endsection
