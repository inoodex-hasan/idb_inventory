<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StorefrontAuthController extends Controller
{
    private function teamId(): int
    {
        return (int) (Team::first()?->id ?? 1);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $teamId = $this->teamId();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'current_team_id' => $teamId,
        ]);

        if (!empty($validated['phone'])) {
            Customer::withoutGlobalScopes()->firstOrCreate(
                ['team_id' => $teamId, 'phone' => $validated['phone']],
                ['name' => $validated['name'], 'email' => $validated['email'], 'is_active' => true]
            );
        }

        $token = $user->createToken('storefront')->plainTextToken;

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'phone']),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken('storefront')->plainTextToken;

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'phone']),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function orders(Request $request): JsonResponse
    {
        $user = $request->user();
        $teamId = $this->teamId();

        $customerIds = Customer::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where(function ($q) use ($user) {
                $q->where('email', $user->email);
                if (!empty($user->phone)) {
                    $q->orWhere('phone', $user->phone);
                }
            })
            ->pluck('id');

        $orders = SalesOrder::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->whereIn('customer_id', $customerIds)
            ->with('items.product:id,name,slug,image')
            ->orderByDesc('id')
            ->paginate(10);

        return response()->json($orders);
    }
}
