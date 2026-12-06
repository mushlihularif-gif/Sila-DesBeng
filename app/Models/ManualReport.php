<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualReport extends Model
{
    use HasFactory, \Illuminate\Database\Eloquent\SoftDeletes;

    protected static function boot()
    {
        parent::boot();

        // Terapkan isolasi wilayah secara otomatis untuk Admin RT/RW
        static::addGlobalScope(new \App\Models\Scopes\RegionIsolationScope('creator'));

        static::saving(function ($model) {
            // Sanitize text fields to prevent stored XSS
            if ($model->isDirty('description')) {
                $model->description = strip_tags($model->description, '<b><i><u><br><p><ul><ol><li>');
            }
            if ($model->isDirty('name')) {
                $model->name = strip_tags($model->name);
            }
            if ($model->isDirty('custom_category') && $model->custom_category !== null) {
                $model->custom_category = trim(strip_tags($model->custom_category));
            }
        });
    }

    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    public static function hasEntryTypeColumn(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('manual_reports', 'entry_type');
    }

    public static function hasCustomCategoryColumn(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('manual_reports', 'custom_category');
    }

    protected $fillable = [
        'entry_type',
        'category',
        'custom_category',
        'name',
        'description',
        'amount',
        'quantity',
        'payment_method',
        'transaction_date',
        'created_by',
        'region_id',
        'proof_image'
    ];

    public function isExpense(): bool
    {
        return ($this->entry_type ?? self::TYPE_INCOME) === self::TYPE_EXPENSE;
    }

    public function scopeIncome($query)
    {
        if (! self::hasEntryTypeColumn()) {
            return $query;
        }

        return $query->where(function ($q) {
            $q->where('entry_type', self::TYPE_INCOME)->orWhereNull('entry_type');
        });
    }

    public function scopeExpense($query)
    {
        if (! self::hasEntryTypeColumn()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('entry_type', self::TYPE_EXPENSE);
    }

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
        'quantity' => 'integer'
    ];

    /**
     * Relasi: Laporan manual milik pengguna (pembuat)
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Cakupan: Filter berdasarkan kategori
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Cakupan: Filter berdasarkan rentang tanggal
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('transaction_date', [$startDate, $endDate]);
    }

    /**
     * Cakupan: Filter berdasarkan tahun ini
     */
    public function scopeCurrentYear($query)
    {
        return $query->whereYear('transaction_date', date('Y'));
    }

    /**
     * Aksesor: Ambil jumlah terformat
     */
    public function getFormattedAmountAttribute()
    {
        return 'Rp ' . number_format($this->amount, 0, ',', '.');
    }

    /**
     * Aksesor: Ambil total (jumlah * kuantitas)
     */
    public function getTotalAttribute()
    {
        return $this->amount * $this->quantity;
    }

    /**
     * Aksesor: Ambil total terformat
     */
    public function getFormattedTotalAttribute()
    {
        return 'Rp ' . number_format($this->total, 0, ',', '.');
    }

    /**
     * Aksesor: Ambil warna badge kategori
     */
    public function getCategoryBadgeAttribute()
    {
        $badges = [
            'penyewaan' => 'warning',
            'gas' => 'danger',
            'mobil' => 'primary',
            'fasilitas' => 'info',
            'pasar' => 'success',
            'belanja_stok' => 'danger',
            'perawatan' => 'warning',
            'operasional' => 'info',
            'lainnya' => 'secondary',
        ];

        return $badges[$this->category] ?? 'secondary';
    }

    /**
     * Aksesor: Ambil label kategori
     */
    public function getCategoryLabelAttribute()
    {
        if ($this->category === 'lainnya' && filled($this->custom_category ?? null)) {
            return $this->custom_category;
        }

        $labels = [
            'penyewaan' => 'Penyewaan Alat',
            'gas' => 'Penjualan Gas LPG',
            'mobil' => 'Transportasi',
            'fasilitas' => 'Fasilitas Umum',
            'pasar' => 'Pasar Daerah',
            'belanja_stok' => 'Belanja Stok Barang / Gas',
            'perawatan' => 'Perawatan & Servis Aset',
            'operasional' => 'Biaya Operasional Desa',
            'lainnya' => $this->isExpense() ? 'Pengeluaran Lainnya' : 'Pendapatan Lainnya',
        ];

        return $labels[$this->category] ?? ucfirst($this->category);
    }
}
