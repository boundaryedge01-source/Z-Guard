<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdatePasswordRequest;
use App\Http\Resources\EmployeeProfileResource;
use App\Support\Crypto\EncryptedFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    public function show(Request $request): EmployeeProfileResource
    {
        return new EmployeeProfileResource(
            $request->user()->employee->load(['position', 'department', 'branch', 'area', 'supervisor']),
        );
    }

    public function updatePhoto(Request $request, EncryptedFiles $files): EmployeeProfileResource
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ], ['photo.required' => 'Pilih foto terlebih dahulu.']);

        $employee = $request->user()->employee;
        if ($employee->photo_path) {
            Storage::disk('local')->delete($employee->photo_path);
        }

        $path = $files->putUploadedFile($request->file('photo'), 'employees/photos', Str::uuid().'.'.$request->file('photo')->extension());
        $employee->update(['photo_path' => $path]);

        return $this->show($request);
    }

    public function photo(Request $request, EncryptedFiles $files): Response
    {
        return $files->response($request->user()->employee->photo_path);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $request->user()->update(['password' => $request->string('password')]);

        return response()->json(['message' => 'Password berhasil diubah.']);
    }
}
