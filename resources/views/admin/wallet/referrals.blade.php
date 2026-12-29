@extends('admin.layout.app')
@section('title')
    Referrals
@endsection
@include('scripts.table')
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
                    The money goes straight into the student's wallet. Changes apply to future rewards only.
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
                <h2>Rewards given (Rs. {{ number_format($rewards->sum('amount')) }})</h2>
            </div>
            <div class="card-body">
                <table class="table datatable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student rewarded</th>
                            <th>Friend who joined</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rewards as $reward)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $reward->referrer?->full_name }}</td>
                                <td>{{ $reward->friend?->full_name }}</td>
                                <td>Rs. {{ number_format($reward->amount) }}</td>
                                <td data-order="{{ $reward->created_at->timestamp }}">{{ $reward->created_at->format('d M Y, h:i A') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
