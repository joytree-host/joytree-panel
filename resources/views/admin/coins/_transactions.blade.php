<table class="table table-hover">
    <thead>
        <tr>
            <th>When</th>
            @if($showUser ?? false)<th>Account</th>@endif
            <th>Type</th>
            <th class="text-right">Amount</th>
            <th class="text-right">Balance after</th>
            <th>Note</th>
            <th>By</th>
        </tr>
    </thead>
    <tbody>
        @forelse($transactions as $transaction)
            <tr>
                <td><span data-toggle="tooltip" title="{{ $transaction->created_at }}">{{ $transaction->created_at->diffForHumans() }}</span></td>
                @if($showUser ?? false)
                    <td><a href="{{ route('admin.coins.user', $transaction->user_id) }}">{{ $transaction->user->username ?? '—' }}</a></td>
                @endif
                <td>{{ $transaction->typeLabel() }}</td>
                <td class="text-right">
                    @if($transaction->amount > 0)
                        <strong class="text-green">+{{ number_format($transaction->amount) }}</strong>
                    @else
                        <strong class="text-red">{{ number_format($transaction->amount) }}</strong>
                    @endif
                </td>
                <td class="text-right">{{ number_format($transaction->balance_after) }}</td>
                <td>{{ $transaction->description }}</td>
                <td>{{ $transaction->actor->username ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ ($showUser ?? false) ? 7 : 6 }}" class="text-center text-muted">No transactions yet.</td></tr>
        @endforelse
    </tbody>
</table>
