<?php

namespace App\Models;

/**
 * A link an account created to show its favorite songs. Only someone holding the random token can see them, and
 * deleting the record switches the link off.
 */
class FavoriteShare extends BaseModel
{
    protected $collection = 'favorite_shares';
}
