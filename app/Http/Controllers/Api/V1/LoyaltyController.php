<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoyaltyResource;
use App\Loyalty\ChooseReward;
use App\Loyalty\Program;
use App\Loyalty\SettleReward;
use App\Models\Driver;
use App\Models\LoyaltyRequest;
use App\Models\LoyaltyReward;
use Illuminate\Http\Request;

/** The driver's points and rewards, once the program is open (ADR 0017). */
class LoyaltyController extends Controller
{
    use ForApprovedDriver;

    public function __construct(private readonly Program $program) {}

    public function show(Request $request): LoyaltyResource
    {
        return new LoyaltyResource($this->member($request));
    }

    public function choose(Request $request, ChooseReward $choose): LoyaltyResource
    {
        $driver = $this->member($request);
        $wish = $request->validate(['reward' => ['required', 'integer'], 'points' => ['nullable', 'integer']]);
        // One the office deleted meanwhile is refused with a reason, like one that is hidden.
        $choose($driver, LoyaltyReward::withTrashed()->findOrFail($wish['reward']), $this->origin($request), isset($wish['points']) ? (int) $wish['points'] : null);

        return new LoyaltyResource($driver);
    }

    public function cancel(Request $request, int $choice, SettleReward $settle): LoyaltyResource
    {
        $driver = $this->member($request);
        $settle->cancel(LoyaltyRequest::query()->whereBelongsTo($driver)->findOrFail($choice), $this->origin($request));

        return new LoyaltyResource($driver);
    }

    private function member(Request $request): Driver
    {
        abort_unless($this->program->isOpen(), 404, __('loyalty.app.closed'));

        return $this->approved($request);
    }
}
