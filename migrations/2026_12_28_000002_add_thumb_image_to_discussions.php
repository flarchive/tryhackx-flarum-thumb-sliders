<?php

use Flarum\Database\Migration;

return Migration::addColumns('discussions', [
    'thumb_image' => ['string', 'length' => 40, 'nullable' => true],
]);
