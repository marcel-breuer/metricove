<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateTodayLayoutRequest;
use App\Models\User;
use App\Services\Dashboard\TodayLayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TodayLayoutController extends Controller
{
    public function __construct(private readonly TodayLayoutService $layouts) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['layout' => $this->layouts->show($this->member($request))]);
    }

    public function update(UpdateTodayLayoutRequest $request): JsonResponse
    {
        return response()->json(['layout' => $this->layouts->update($this->member($request), $request->layout())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->layouts->reset($this->member($request));

        return response()->json(['layout' => []]);
    }

    private function member(Request $request): User
    {
        $member = $request->user('web');
        abort_unless($member instanceof User, 401);

        return $member;
    }
}
