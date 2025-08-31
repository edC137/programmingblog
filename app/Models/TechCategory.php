<?php

namespace App\Models;

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;

class TechCategory extends Model
{
    protected $fillable = ['name','slug','color','icon'];
    
     public function posts() {
        return $this->belongsToMany(Post::class);
    }
}
