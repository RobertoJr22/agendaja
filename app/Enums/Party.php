<?php

namespace App\Enums;

/** Quem fez a ação: o dono do negócio ou o cliente. */
enum Party: string
{
    case Owner = 'owner';
    case Customer = 'customer';
}
