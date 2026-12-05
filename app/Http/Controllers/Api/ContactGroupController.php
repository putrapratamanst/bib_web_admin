<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactGroupStoreRequest;
use App\Http\Resources\ContactGroupResource;
use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ContactGroupController extends Controller
{
    public function index()
    {
        $contactGroups = ContactGroup::orderBy('name', 'asc')->get();

        return ContactGroupResource::collection($contactGroups);
    }

    public function datatables()
    {
        $contactGroups = ContactGroup::orderBy('name', 'asc')->get();
        $usedContactGroupIds = Contact::withoutGlobalScopes()
            ->whereIn('contact_group_id', $contactGroups->pluck('id'))
            ->distinct()
            ->pluck('contact_group_id')
            ->flip();

        return DataTables::of($contactGroups)
                ->addColumn('action', function (ContactGroup $contactGroup) use ($usedContactGroupIds) {
                    if (auth()->user()->role !== 'admin') {
                        return '';
                    }

                    return '<a href="' . route('master.contact-groups.edit', $contactGroup->id) . '" class="btn btn-sm btn-warning">Edit</a>
                        <button class="btn btn-sm btn-danger btn-delete" data-id="' . $contactGroup->id . '" data-in-use="' . ($usedContactGroupIds->has($contactGroup->id) ? 'true' : 'false') . '">Delete</button>';
                })
                ->rawColumns(['action'])
                ->make(true);
    }

    public function select2(Request $request)
    {
        $search = $request->q;

        $contactGroups = ContactGroup::where('name', 'like', "%$search%")
            ->orderBy('name', 'asc')
            ->get();

        $formattedUsers = $contactGroups->map(function ($d) {
            return ['id' => $d->id, 'text' => $d->name];
        });

        return response()->json([
            'items' => $formattedUsers
        ]);
    }

    public function store(ContactGroupStoreRequest $request)
    {
        try {
            $data = $request->validated();

            $contactGroup = ContactGroup::create($data);

            return response()->json([
                'message' => 'Data has been created',
                'data' => new ContactGroupResource($contactGroup)
            ], 201);
        }
        catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function update(ContactGroupStoreRequest $request, $id)
    {
        $contactGroup = ContactGroup::findOrFail($id);
        $contactGroup->update($request->validated());

        return response()->json([
            'message' => 'Data has been updated',
            'data' => new ContactGroupResource($contactGroup->fresh())
        ]);
    }

    public function destroy($id)
    {
        return DB::transaction(function () use ($id) {
            $contactGroup = ContactGroup::whereKey($id)->lockForUpdate()->firstOrFail();

            if (Contact::withoutGlobalScopes()->where('contact_group_id', $contactGroup->id)->exists()) {
                return response()->json([
                    'message' => 'Contact Group tidak dapat dihapus karena masih digunakan oleh Contact.'
                ], 422);
            }

            $contactGroup->delete();

            return response()->json([
                'message' => 'Contact Group berhasil dihapus.'
            ]);
        });
    }
}
