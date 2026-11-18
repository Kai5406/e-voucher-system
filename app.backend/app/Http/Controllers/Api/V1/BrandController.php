<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OfficeResource;
use App\Models\Tenant;
use App\Services\BrandService;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The office's look: read it, change it, and serve the donor's logo.
 */
class BrandController extends Controller
{
    public function __construct(private readonly BrandService $brands) {}

    /**
     * The donor's logo. Public, like any logo on a letterhead: an `<img>`
     * cannot send a sign-in, and the picker shows it before an office is open.
     */
    public function logo(string $office): Response
    {
        $tenant = Tenant::query()->where('code', $office)->where('is_active', true)->firstOrFail();
        $path = $this->brands->logoPath($tenant) ?? abort(404);

        return response((string) Storage::disk(BrandService::DISK)->get($path), 200, [
            'Content-Type' => $this->brands->logoMime($path),
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(): OfficeResource
    {
        return OfficeResource::make(Tenancy::tenant());
    }

    public function update(Request $request): OfficeResource
    {
        $data = $request->validate([
            'programme_line' => ['nullable', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'donor_name' => ['nullable', 'string', 'max:60'],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $office = $this->brands->update(Tenancy::tenant(), $data);

        return OfficeResource::make($office);
    }

    public function uploadLogo(Request $request): OfficeResource
    {
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
        ]);

        $office = Tenancy::tenant();
        $this->brands->storeLogo($office, $request->file('logo'));

        return OfficeResource::make($office);
    }

    public function removeLogo(): OfficeResource
    {
        $office = Tenancy::tenant();
        $this->brands->removeLogo($office);

        return OfficeResource::make($office);
    }
}
