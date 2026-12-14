<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappPesan extends Model
{
    protected $table = 'whatsapp_pesan';

    protected $fillable = ['provider_message_id', 'nomor', 'teks', 'balasan', 'status'];
}
