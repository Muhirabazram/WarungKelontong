<?php

namespace App\Gudang;

use RuntimeException;

/** SKU tidak terdaftar di layanan inventori. */
class StokTidakDikenal extends RuntimeException
{
}
