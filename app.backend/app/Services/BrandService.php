<?php

namespace App\Services;

use App\Models\Tenant;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * How each office looks: its name line, colours and the donor's logo.
 *
 * Donors want their name on the programme they fund, so every screen, PDF and
 * email shows the office's brand. Nothing set means today's look, so IFAD
 * looks the same as before offices existed. Before signing in there is no
 * office, and the brand is SAPP II's alone.
 */
class BrandService
{
    public const DISK = 'local';

    /** Hex colours only, so a stored value can go straight into CSS. */
    private const COLOUR = '/^#[0-9a-fA-F]{6}$/';

    /** No SVG: an uploaded SVG can carry a script, and it would be served from the API's own address. */
    private const LOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg'];

    /**
     * The office's brand with every gap filled.
     *
     * @return array{programme_line: string, tagline: string|null, primary_color: string, accent_color: string, donor_name: string, has_donor_logo: bool}
     */
    public function forOffice(?Tenant $office): array
    {
        if ($office === null) {
            return [
                'programme_line' => 'Ministry of Agriculture · SAPP II',
                'tagline' => null,
                'primary_color' => '#006eb6',
                'accent_color' => '#f9a825',
                'donor_name' => 'SAPP II',
                'has_donor_logo' => false,
            ];
        }

        $brand = $office->brand ?? [];

        return [
            'programme_line' => $brand['programme_line'] ?? "Ministry of Agriculture · SAPP II · {$office->name}",
            'tagline' => $brand['tagline'] ?? null,
            'primary_color' => $brand['primary_color'] ?? '#006eb6',
            'accent_color' => $brand['accent_color'] ?? '#f9a825',
            'donor_name' => $brand['donor_name'] ?? $office->name,
            'has_donor_logo' => $this->logoPath($office) !== null,
        ];
    }

    /** The brand of the office being worked in. */
    public function current(): array
    {
        return $this->forOffice(Tenancy::tenant());
    }

    /**
     * What a client needs: the brand, and where to fetch the donor's logo.
     * The logo URL changes when the logo does, so a browser never keeps an
     * old one.
     *
     * @return array<string, mixed>
     */
    public function forClient(Tenant $office): array
    {
        $brand = $this->forOffice($office);
        $path = $this->logoPath($office);

        return $brand + [
            'donor_logo_url' => $path === null ? null : route('brand.donor-logo', [
                'office' => $office->code,
                'v' => substr(md5((string) Storage::disk(self::DISK)->lastModified($path)), 0, 8),
            ]),
        ];
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    public function update(Tenant $office, array $fields): Tenant
    {
        foreach (['primary_color', 'accent_color'] as $colour) {
            if (filled($fields[$colour] ?? null) && preg_match(self::COLOUR, (string) $fields[$colour]) !== 1) {
                throw ValidationException::withMessages([$colour => 'Use a colour like #003399.']);
            }
        }

        $brand = $office->brand ?? [];
        foreach (['programme_line', 'tagline', 'primary_color', 'accent_color', 'donor_name'] as $key) {
            if (array_key_exists($key, $fields)) {
                $value = trim((string) $fields[$key]);
                if ($value === '') {
                    unset($brand[$key]);
                } else {
                    $brand[$key] = $value;
                }
            }
        }

        Auditor::track($office);
        $office->brand = $brand === [] ? null : $brand;
        $office->save();
        Auditor::logChange('office.brand_updated', $office);

        return $office;
    }

    /** Keep the donor's logo for an office, replacing the one before. */
    public function storeLogo(Tenant $office, UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;

        if (! isset(self::LOGO_TYPES[$ext])) {
            throw ValidationException::withMessages(['logo' => 'Use a PNG or JPG file.']);
        }

        $this->removeLogo($office);
        Storage::disk(self::DISK)->putFileAs("brand/{$office->id}", $file, "donor.{$ext}");

        Auditor::log('office.logo_updated', $office, ['type' => $ext]);
    }

    public function removeLogo(Tenant $office): void
    {
        Storage::disk(self::DISK)->deleteDirectory("brand/{$office->id}");
    }

    public function logoPath(Tenant $office): ?string
    {
        foreach (array_keys(self::LOGO_TYPES) as $ext) {
            $path = "brand/{$office->id}/donor.{$ext}";
            if (Storage::disk(self::DISK)->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function logoMime(string $path): string
    {
        return self::LOGO_TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    /**
     * The logo inline, for a PDF: the PDF renderer cannot fetch a URL that
     * needs the app, and an inline image always prints.
     */
    public function logoDataUri(?Tenant $office): ?string
    {
        $path = $office === null ? null : $this->logoPath($office);

        if ($path === null) {
            return null;
        }

        return 'data:'.$this->logoMime($path).';base64,'.base64_encode((string) Storage::disk(self::DISK)->get($path));
    }
}
