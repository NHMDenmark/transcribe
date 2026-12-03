<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ValidatedField extends Model
{
    // Table Name
    protected $table = 'validated_fields';
    // Primary Key
    public $primaryKey = 'id';

	public function specimen() {
        return $this->belongsTo(Specimen::class, 'specimen_id', 'id');
	}
	
	public function field() {
        return $this->belongsTo(Field::class);
	}

	public function user(){
        return $this->belongsTo(User::class);
	}

}
