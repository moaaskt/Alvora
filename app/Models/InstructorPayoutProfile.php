<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstructorPayoutProfile extends Model
{
    use HasFactory;

    public const PIX_TYPES = [
        'cpf' => 'CPF',
        'cnpj' => 'CNPJ',
        'email' => 'E-mail',
        'phone' => 'Telefone',
        'random' => 'Chave aleatória',
    ];

    protected $fillable = [
        'instructor_profile_id', 'user_id', 'pix_key_type', 'pix_key',
        'pix_key_masked', 'holder_name', 'status',
    ];

    protected $hidden = ['pix_key'];

    protected function casts(): array
    {
        return [
            // Criptografia em repouso com a APP_KEY; nunca texto puro no banco.
            'pix_key' => 'encrypted',
        ];
    }

    public function instructorProfile(): BelongsTo
    {
        return $this->belongsTo(InstructorProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function maskPixKey(string $type, string $key): string
    {
        $key = trim($key);

        return match ($type) {
            'email' => (function () use ($key) {
                [$local, $domain] = array_pad(explode('@', $key, 2), 2, '');
                $visible = mb_substr($local, 0, 2);

                return $visible.str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
            })(),
            'cpf', 'cnpj', 'phone' => '•••'.substr(preg_replace('/\D/', '', $key), -4),
            default => mb_substr($key, 0, 4).'••••'.mb_substr($key, -4),
        };
    }
}
