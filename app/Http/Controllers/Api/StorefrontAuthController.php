<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Team;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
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

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        Password::sendResetLink(['email' => $validated['email']]);

        return response()->json([
            'message' => 'If an account exists for that email, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $status = Password::reset($validated, function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => 'Password has been reset successfully.']);
    }

    public function wishlist(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = Wishlist::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('user_id', $user->id)
            ->with('product:id,name,slug,unit_price,offer_percent,image')
            ->latest('id')
            ->get()
            ->filter(fn ($w) => $w->product !== null)
            ->map(fn ($w) => [
                'product_id' => $w->product->id,
                'name' => $w->product->name,
                'slug' => $w->product->slug,
                'unit_price' => (float) $w->product->unit_price,
                'offer_percent' => (float) ($w->product->offer_percent ?? 0),
                'image_url' => $w->product->image_url,
            ])
            ->values();

        return response()->json([
            'data' => $items,
            'meta' => ['total' => $items->count()],
        ]);
    }

    public function addWishlist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
        ]);

        $teamId = $this->teamId();
        $product = Product::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->where('is_published', true)
            ->findOrFail($validated['product_id']);

        Wishlist::withoutGlobalScopes()->firstOrCreate([
            'team_id' => $teamId,
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return response()->json(['message' => 'Added to wishlist.'], 201);
    }

    public function removeWishlist(Request $request, int $productId): JsonResponse
    {
        Wishlist::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('user_id', $request->user()->id)
            ->where('product_id', $productId)
            ->delete();

        return response()->json(['message' => 'Removed from wishlist.']);
    }
}
