<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => fn (Builder $schema) => $schema->getConnection()->table('settings')->where('key', 'tryhackx-thumb-sliders.avatar_mode')->delete(),
    'down' => fn (Builder $schema) => null,
];
