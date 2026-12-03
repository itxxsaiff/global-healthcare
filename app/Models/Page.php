<?php

namespace App\Models;

use App\Support\Business;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['slug', 'title', 'body', 'meta_description'];

    /** The body with placeholders such as {business_name} filled in from Settings. */
    public function renderedBody(): string
    {
        return Business::render((string) $this->body);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
