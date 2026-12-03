<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecifyField extends Model
{
    // Table Name
    protected $table = 'specify_fields';
    // Primary Key
    public $primaryKey = 'id';
	
	public function field() {
        return $this->belongsTo(Field::class);
	}

}
