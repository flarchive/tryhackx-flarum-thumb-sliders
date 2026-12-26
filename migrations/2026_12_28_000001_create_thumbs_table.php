<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('tryhackx_thumbs', function (Blueprint $table) {
    $table->increments('id');
    $table->char('url_hash', 40)->unique();
    $table->text('url');
    $table->unsignedInteger('post_id')->nullable()->index();
    $table->unsignedTinyInteger('state')->default(0)->index();
    $table->string('path', 160)->nullable();
    $table->unsignedSmallInteger('width')->nullable();
    $table->unsignedSmallInteger('height')->nullable();
    $table->unsignedTinyInteger('tries')->default(0);
    $table->dateTime('failed_since')->nullable();
    $table->dateTime('checked_at')->nullable()->index();
    $table->dateTime('created_at');
});
