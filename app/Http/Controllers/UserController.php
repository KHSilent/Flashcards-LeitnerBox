<?php

namespace App\Http\Controllers;

use App\Models\CategoryAccess;
use App\Models\FlashcardCategory;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const AVAILABLE_ROLES = ['manageUser', 'accessAllCategories'];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeManageUsers($request);

        $perPage = min(max((int) $request->integer('per_page', 10), 5), 50);
        $users = User::query()
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json([
            'users' => collect($users->items())->map(fn (User $user) => user_payload($user))->values(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
            'roles' => self::AVAILABLE_ROLES,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManageUsers($request);

        $data = $this->validateUser($request, new User, true);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'is_active' => $data['is_active'] ?? true,
            'roles' => $this->normalizeRoles($data['roles'] ?? []),
        ]);

        return response()->json(['user' => user_payload($user)], 201);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $this->authorizeManageUsers($request);

        return response()->json([
            'user' => user_payload($user),
            'roles' => self::AVAILABLE_ROLES,
            'categories' => $this->categoryAccessPayload($user),
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorizeManageUsers($request);

        $data = $this->validateUser($request, $user, false);

        if ($request->user()->is($user) && array_key_exists('is_active', $data) && ! $data['is_active']) {
            abort(422, 'You cannot deactivate your own account.');
        }

        $roles = $this->normalizeRoles($data['roles'] ?? []);
        $isActive = $data['is_active'] ?? $user->is_active;
        $this->guardLastActiveManager($user, $isActive, $roles);

        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'is_active' => $isActive,
            'roles' => $roles,
        ];

        if (! empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }

        $user->forceFill($payload)->save();

        return response()->json(['user' => user_payload($user->refresh())]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorizeManageUsers($request);

        if ($request->user()->is($user)) {
            abort(422, 'You cannot delete your own account.');
        }

        $user->delete();

        return response()->json(['ok' => true]);
    }

    public function updateCategoryAccesses(Request $request, User $user): JsonResponse
    {
        $this->authorizeManageUsers($request);

        $data = $request->validate([
            'accesses' => ['present', 'array'],
            'accesses.*.category_id' => ['required', 'integer', 'exists:flashcard_categories,id', 'distinct'],
            'accesses.*.has_access' => ['required', 'boolean'],
            'accesses.*.can_edit' => ['required', 'boolean'],
            'accesses.*.previous' => ['sometimes', 'array:has_access,can_edit'],
            'accesses.*.previous.has_access' => ['required_with:accesses.*.previous', 'boolean'],
            'accesses.*.previous.can_edit' => ['required_with:accesses.*.previous', 'boolean'],
        ]);

        DB::transaction(function () use ($user, $data) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $requested = collect($data['accesses'])->keyBy('category_id');
            $existing = CategoryAccess::query()
                ->where('user_id', $user->id)
                ->whereIn('flashcard_category_id', $requested->keys())
                ->lockForUpdate()
                ->get()
                ->keyBy('flashcard_category_id');

            foreach ($requested as $item) {
                $hasAccess = (bool) $item['has_access'] || (bool) $item['can_edit'];
                $next = ['has_access' => $hasAccess, 'can_edit' => (bool) $item['can_edit']];
                $access = $existing->get($item['category_id']);

                if (isset($item['previous'])) {
                    $previous = [
                        'has_access' => (bool) $item['previous']['has_access'] || (bool) $item['previous']['can_edit'],
                        'can_edit' => (bool) $item['previous']['can_edit'],
                    ];
                    // An unchanged row from an old form must never undo a later grant.
                    if ($next === $previous) {
                        continue;
                    }
                    $current = ['has_access' => $access !== null, 'can_edit' => (bool) $access?->can_edit];
                    abort_if($previous !== $current && $next !== $current, 409, 'Category access changed since this page was loaded. Refresh and review the permissions before saving again.');
                }

                if (! $hasAccess) {
                    if ($access) {
                        $access->studyCards()->delete();
                        $access->delete();
                    }

                    continue;
                }

                $access ??= new CategoryAccess([
                    'user_id' => $user->id,
                    'flashcard_category_id' => $item['category_id'],
                ]);

                $access->can_edit = (bool) $item['can_edit'];
                if ($access->steps === null) {
                    $access->steps = CategoryAccess::DEFAULT_STEPS;
                }
                $access->save();
            }
        });

        return response()->json([
            'categories' => $this->categoryAccessPayload($user->refresh()),
        ]);
    }

    private function authorizeManageUsers(Request $request): void
    {
        abort_unless($request->user()?->hasRole('manageUser'), 403);
    }

    private function validateUser(Request $request, User $user, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8'],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in(self::AVAILABLE_ROLES)],
        ]);
    }

    private function normalizeRoles(array $roles): array
    {
        return collect($roles)
            ->filter(fn (string $role) => in_array($role, self::AVAILABLE_ROLES, true))
            ->unique()
            ->values()
            ->all();
    }

    private function guardLastActiveManager(User $user, bool $willBeActive, array $roles): void
    {
        $isActiveManager = $user->is_active && $user->hasRole('manageUser');
        $willRemainManager = $willBeActive && in_array('manageUser', $roles, true);

        if (! $isActiveManager || $willRemainManager) {
            return;
        }

        $activeManagerCount = User::query()
            ->where('is_active', true)
            ->whereJsonContains('roles', 'manageUser')
            ->count();

        abort_if($activeManagerCount <= 1, 422, 'The last active user manager cannot be deactivated or lose the manage-user role.');
    }

    private function categoryAccessPayload(User $user): array
    {
        $accesses = CategoryAccess::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('flashcard_category_id');

        return FlashcardCategory::query()
            ->withCount('flashcards')
            ->orderBy('name')
            ->get()
            ->map(fn (FlashcardCategory $category) => [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'name' => $category->name,
                'flashcards_count' => $category->flashcards_count,
                'has_access' => $accesses->has($category->id),
                'can_edit' => (bool) $accesses->get($category->id)?->can_edit,
            ])
            ->values()
            ->all();
    }
}
