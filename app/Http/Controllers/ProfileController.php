<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasswordUpdateRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        return view('profile.index', ['user' => $request->user()]);
    }

    public function update(ProfileUpdateRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = $request->user();

        DB::transaction(function () use ($user, $data): void {
            $before = $user->only(array_keys($data));
            $user->update($data);
            $this->logger->log('profile.updated', $user, ['before' => $before, 'after' => $user->only(array_keys($data))]);
        });

        return ApiResponse::success('Profil diperbarui.', ['name' => $user->name]);
    }

    public function updatePassword(PasswordUpdateRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data): void {
            $request->user()->changePassword($data['password'], $request->session()->getId());
            $this->logger->log('profile.password', $request->user());
        });

        return ApiResponse::success('Password diperbarui.');
    }
}
