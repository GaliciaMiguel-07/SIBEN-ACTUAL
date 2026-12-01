<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EducacionAdicional extends Model
{
    protected $table = 'educacion_adicional';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'id_escuela',
        'tipo',
        'nombre',
        'matricula',
    ];

    public function escuela()
    {
        return $this->belongsTo(Escuela::class, 'id_escuela', 'id');
    }
}
