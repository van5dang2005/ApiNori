<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request)
    {
        $this->authorize('viewAny', Customer::class);

        $query = Customer::with('assign_users')
            ->visibleFor($request->user());

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%");
            });
        }
        if ($request->has('is_archived')) {
            $query->where('is_archived', $request->boolean('is_archived') ? 1 : 0);
        }
        $customers = $query
            ->latest()
            ->paginate($request->get('per_page', 12));

        return response()->json($customers);
    }

    public function show(Customer $customer)
    {
        $this->authorize('view', $customer);

        return $customer->load('assign_users');
    }

    public function store(Request $request)
    {
        $this->authorize('create', Customer::class);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:customers,email'],
            'status' => ['nullable', 'in:active,inactive,pending'],
            'is_public' => ['nullable', 'boolean'],
            'is_viewer' => ['nullable', 'boolean'],
            'is_sale' => ['nullable', 'boolean'],
            'is_logistics' => ['nullable', 'boolean'],
            'assign_users' => ['nullable', 'array'],
            'assign_users.*' => ['integer', 'exists:users,id'],
        ]);

        $assignUsers = $validated['assign_users'] ?? [];

        if(!empty($assignUsers)){
             if($request->get('is_public') == true || $request->get('is_sale') == true || $request->get('is_viewer') == true)
                abort(403, 'Cannot assign users to a public/sale/viewer customer');
        }

        DB::transaction(function () use (&$customer, $validated, $assignUsers) {
            $customer = Customer::create($validated);

            if (!empty($assignUsers)) {
               $customer->assign_users()->createMany(
                    collect($assignUsers)->map(fn ($userId) => [
                        'user_id' => $userId,
                    ])->toArray()
                );
            }
        });

        return $customer->load('assign_users');
    }
    public function update(Request $request, Customer $customer)
    {
        $this->authorize('update', $customer);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                Rule::unique('customers', 'email')->ignore($customer->id),
            ],
            'status' => ['nullable', 'in:active,inactive,pending'],
            'is_public' => ['nullable', 'boolean'],
            'is_viewer' => ['nullable', 'boolean'],
            'is_sale' => ['nullable', 'boolean'],
            'is_logistics' => ['nullable', 'boolean'],
            'is_archived' => ['nullable', 'boolean'],
            'assign_users' => ['nullable', 'array'],
            'assign_users.*' => ['integer', 'exists:users,id'],
        ]);

       $assignUsers = $validated['assign_users'] ?? [];

        if(!empty($assignUsers)){
            if($request->get('is_public') == true || $request->get('is_sale') == true || $request->get('is_viewer') == true)
                abort(403, 'Cannot assign users to a public/sale/viewer customer');
        }


        DB::transaction(function () use ($customer, $validated, $assignUsers) {
            $customer->update($validated);
            $customer->assign_users()->delete();
            if (!empty($assignUsers)) {
                $customer->assign_users()->createMany(
                    collect($assignUsers)->map(fn ($userId) => [
                        'user_id' => $userId,
                    ])->toArray()
                );
            }
        });

        return $customer->load('assign_users');
    }


    public function archive(Request $request, Customer $customer)
    {
        $this->authorize('delete', $customer);
        $validated = $request->validate([
            'is_archived' => ['required', 'boolean'],
        ]);
        $customer->update(['is_archived' => $validated['is_archived']]);

        return response()->json([
            'data' => $customer,
            'message' => 'Customer archived successfully'
        ], 200);
    }
}
