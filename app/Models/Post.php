<?php

namespace App\Models;

use App\Models\Tag;
use App\Models\Category;
use App\Models\TechCategory;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    // protected $fillable = [...];
    protected $fillable = [
        'author_id',
        'title',
        'slug',
        'category_id',
        'excerpt',
        'content_md',
        'content_html',
        'published_at',
        'cover_image',
        'reading_time',
        'difficulty',
        'source_path',
        'source_sha',
    ];
    protected $casts = ['published_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
     public function category() {
        return $this->belongsTo(Category::class);
    }
    public function techCategories() {
        return $this->belongsToMany(TechCategory::class);
    }
    public function tags() {
        return $this->belongsToMany(Tag::class);
    }
}
