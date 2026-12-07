<?php

namespace App\Models;

class CuentaWeb extends User
{
    protected $connection = 'artcraft_web';

    protected $table = 'users';
}