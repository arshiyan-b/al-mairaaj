@extends('admin.layout.app')
@section('title')
    Referrals
@endsection
@include('scripts.table')
@include('scripts.disable_submit_button')
@section('content')
    <div class="container">
        @include('admin.layout.alerts')

        <div class="card mb-4">
            <div class="card-header">
                <h2>Referral settings</h2>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    A student earns the reward when someone registers with their code and then pays for their first whole batch: either the batch price in one go, or every class of a batch that charges for each class.
                    Free and canceled classes don't need to be paid for. If a batch has fewer classes than its "Total Classes", the reward waits until the rest are added and paid for, or the batch ends.
                    You then approve the reward below, which adds the money to the student's wallet. Changes apply to future rewards only.
                </p>
                <form action="{{ route('admin.referrals.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="reward_amount" class="form-label">Reward for each friend (Rs.)</label>
                            <input type="number" name="reward_amount" id="reward_amount" class="form-control" min="0" max="100000" step="1" required
                                value="{{ old('reward_amount', $settings->reward_amount) }}">
                            <div class="form-text">Set to 0 to stop rewards.</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="max_rewards" class="form-label">Rewarded friends allowed per student</label>
                            <input type="number" name="max_rewards" id="max_rewards" class="form-control" min="0" max="1000" step="1" required
                                value="{{ old('max_rewards', $settings->max_rewards) }}">
                            <div class="form-text">After this many, nobody else can register with the student's code. Set to 0 for no rewards and no limit on the code.</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Save settings</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Referrals (Rs. {{ number_format($rewards->where('status', 'approved')->sum('amount')) }} given)</h2>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    <strong>Incomplete:</strong> the friend joined but hasn't paid for a whole batch yet.
                    <strong>Pending:</strong> the friend has paid, and the reward is waiting for your approval.
                    <strong>Approved:</strong> the money is in the student's wallet.
                </p>
                <div class="row mb-3">
                    <div class="col-md-3">
                        <select data-filter-column="4" class="form-select" aria-label="Filter by status">
                            <option value="">All Statuses</option>
                            <option value="Pending">Pending</option>
                            <option value="Approved">Approved</option>
                            <option value="Incomplete">Incomplete</option>
                        </select>
                    </div>
                </div>
                <table class="table datatable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student to reward</th>
                            <th>Friend who joined</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rewards as $reward)
                            @php $date = $reward->approved_at ?? $reward->created_at; @endphp
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $reward->referrer?->full_name }}</td>
                                <td>
                                    {{ $reward->friend?->full_name }}
                                    @if ($reward->status === 'pending' && ($money = $payments[$reward->friend_id] ?? null))
                                        <div class="small text-muted">
                                            Paid Rs. {{ number_format($money['paid']) }} for classes.
                                            Topped up Rs. {{ number_format($money['topped_up']) }}, got Rs. {{ number_format($money['free_credit']) }} from vouchers and referrals.
                                        </div>
                                    @endif
                                </td>
                                <td data-order="{{ $reward->amount }}">Rs. {{ number_format($reward->amount) }}</td>
                                <td>@include('admin.partials.status', ['status' => $reward->status])</td>
                                <td data-order="{{ $date->timestamp }}">{{ $date->format('d M Y, h:i A') }}</td>
                                <td>
                                    @if ($reward->status === 'pending')
                                        <form action="{{ route('admin.referrals.approve', $reward) }}" method="POST"
                                            onsubmit="return confirm(this.dataset.question)"
                                            data-question="Add Rs. {{ number_format($reward->amount) }} to {{ $reward->referrer?->full_name }}'s wallet?">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-primary">Approve</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @foreach ($incomplete as $friend)
                            <tr>
                                <td>{{ $rewards->count() + $loop->iteration }}</td>
                                <td>{{ $friend->referrer?->full_name }}</td>
                                <td>{{ $friend->full_name }}</td>
                                <td data-order="0">{{ $atLimit->contains($friend->referred_by_id) ? 'None: limit reached' : '-' }}</td>
                                <td>@include('admin.partials.status', ['status' => 'incomplete'])</td>
                                <td data-order="{{ $friend->created_at->timestamp }}">{{ $friend->created_at->format('d M Y, h:i A') }}</td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
