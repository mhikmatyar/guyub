<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perumahan. Satu-satunya model domain tanpa `tenant_id`.
 */
#[Fillable(['name', 'slug', 'public_access_code', 'go_live_date', 'timezone', 'settings'])]
#[Hidden(['public_access_code'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'go_live_date' => 'date',
            'settings' => 'array',
        ];
    }

    /**
     * Nominal tombol cepat di layar petugas bila admin belum mengaturnya.
     *
     * @var list<int>
     */
    public const DEFAULT_QUICK_AMOUNTS = [500, 1000, 2000, 5000];

    /**
     * Nominal tombol cepat di layar petugas (rupiah, urut naik).
     *
     * @return list<int>
     */
    public function quickAmounts(): array
    {
        $amounts = $this->settings['quick_amounts'] ?? null;

        return is_array($amounts) && $amounts !== []
            ? array_values(array_map('intval', $amounts))
            : self::DEFAULT_QUICK_AMOUNTS;
    }

    /**
     * Path logo di disk penyimpanan (bukan URL). Null bila belum ada logo.
     */
    public function logoPath(): ?string
    {
        return $this->settings['logo_path'] ?? null;
    }

    /**
     * Ubah sebagian isi `settings` tanpa menghapus kunci lain.
     *
     * @param  array<string, mixed>  $values
     */
    public function mergeSettings(array $values): static
    {
        $this->settings = [...($this->settings ?? []), ...$values];

        return $this;
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
