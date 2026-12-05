<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\ContactGroup;
use Illuminate\Http\Request;

class ContactGroupController extends Controller
{
    public function index()
    {
        return view('master.contact-group.index');
    }

    public function create()
    {
        return view('master.contact-group.create');
    }

    public function edit($id)
    {
        $contactGroup = ContactGroup::findOrFail($id);

        return view('master.contact-group.edit', compact('contactGroup'));
    }
}
