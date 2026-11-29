<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStaffMember extends FormRequest
{
    public function rules(): array
    {
        $staff = $this->route('staff');
        $required = $staff ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'user_name' => [...$required, 'string', 'max:255', Rule::unique('users')->ignore($staff)],
            'email' => [...$required, 'email', 'max:255', Rule::unique('users')->ignore($staff)],
            'phone' => ['nullable', 'string', 'max:255', Rule::unique('users')->ignore($staff)],
            'password' => [...$required, 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'role' => [...$required, Rule::in(User::STAFF_ROLES)],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ];
    }
}
