@extends('layouts.admin')

@section('title')
    Store Listings
@endsection

@section('content-header')
    <h1>Store Listings<small>Bots and games that people published. Look at each one before it is shown to everybody.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Store Listings</li>
    </ol>
@endsection

@section('content')
<div class="row">
    <div class="col-xs-12">
        <div class="nav-tabs-custom nav-tabs-floating">
            <ul class="nav nav-tabs">
                @foreach(['pending' => 'Waiting for review', 'approved' => 'Shown', 'rejected' => 'Rejected'] as $key => $label)
                    <li class="{{ $status === $key ? 'active' : '' }}">
                        <a href="{{ route('admin.listings', ['status' => $key]) }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>

<div class="row">
    @forelse($listings as $listing)
        <div class="col-md-6 col-xs-12">
            <div class="box box-{{ $status === 'approved' ? 'success' : ($status === 'rejected' ? 'danger' : 'warning') }}">
                <div class="box-header with-border">
                    <h3 class="box-title">
                        @if($listing->icon)
                            <img src="{{ route('store.media', ['listing' => $listing->id, 'file' => $listing->icon]) }}" alt="" style="width:36px;height:36px;border-radius:8px;margin-right:8px;vertical-align:middle;">
                        @endif
                        {{ $listing->name }}
                        <small>{{ $listing->type === 'bot' ? 'Bot' : 'Game' }} &middot; {{ $listing->category }} &middot; by {{ $listing->user->username ?? 'deleted user' }}</small>
                    </h3>
                </div>
                <div class="box-body">
                    <p><strong>{{ $listing->tagline }}</strong></p>
                    <p style="white-space: pre-line;">{{ $listing->description }}</p>
                    @if(!empty($listing->features))
                        <p class="no-margin-bottom"><strong>Features</strong></p>
                        <ul>@foreach($listing->features as $f)<li>{{ $f }}</li>@endforeach</ul>
                    @endif
                    @if($listing->how_to)
                        <p class="no-margin-bottom"><strong>How to use / join</strong></p>
                        <p style="white-space: pre-line;">{{ $listing->how_to }}</p>
                    @endif
                    <ul class="list-unstyled">
                        @foreach($listing->links ?? [] as $link)<li>{{ ucfirst($link['type']) }}: <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $link['url'] }}</a></li>@endforeach
                        @if($listing->repo)<li>GitHub: <a href="https://github.com/{{ $listing->repo }}" target="_blank" rel="noopener noreferrer">{{ $listing->repo }}</a></li>@endif
                        @if($listing->website_url)<li>Website: <a href="{{ $listing->website_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $listing->website_url }}</a></li>@endif
                        @if($listing->video_url)<li>Video: <a href="{{ $listing->video_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $listing->video_url }}</a></li>@endif
                    </ul>
                    @if(!empty($listing->screenshots))
                        <div style="display:flex;gap:8px;overflow-x:auto;">
                            @foreach($listing->screenshots as $shot)
                                <a href="{{ route('store.media', ['listing' => $listing->id, 'file' => $shot]) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('store.media', ['listing' => $listing->id, 'file' => $shot]) }}" alt="" style="height:120px;border-radius:6px;">
                                </a>
                            @endforeach
                        </div>
                    @endif
                    @if($listing->reject_reason)
                        <p class="text-danger" style="margin-top:10px;">Rejected: {{ $listing->reject_reason }}</p>
                    @endif
                </div>
                <div class="box-footer">
                    <form action="{{ route('admin.listings.reject', $listing->id) }}" method="POST" class="form-inline" style="display:inline-block;">
                        {!! csrf_field() !!}
                        <input type="text" name="reason" class="form-control input-sm" placeholder="Reason, shown to the author" maxlength="255" required>
                        <button class="btn btn-sm btn-warning">Reject</button>
                    </form>
                    <form action="{{ route('admin.listings.delete', $listing->id) }}" method="POST" style="display:inline-block;" onsubmit="return confirm('Delete this listing and its pictures for good?');">
                        {!! csrf_field() !!}
                        {!! method_field('DELETE') !!}
                        <button class="btn btn-sm btn-danger pull-right"><i class="fa fa-trash-o"></i></button>
                    </form>
                    @if($status !== 'approved')
                        <form action="{{ route('admin.listings.approve', $listing->id) }}" method="POST" class="pull-right" style="margin-right:6px;">
                            {!! csrf_field() !!}
                            <button class="btn btn-sm btn-success">Approve</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-xs-12">
            <div class="box"><div class="box-body text-center text-muted">Nothing here.</div></div>
        </div>
    @endforelse
</div>

<div class="text-center">{{ $listings->links() }}</div>
@endsection
