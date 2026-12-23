<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Feedback anonimo 👍/👎 dopo l'upload. Nessun IP e nessun legame con il file. */
class Feedback extends Model
{
    protected $table = 'feedback';

    protected $fillable = ['positive', 'comment', 'context'];

    protected function casts(): array
    {
        return ['positive' => 'boolean', 'handled_at' => 'datetime'];
    }
}
