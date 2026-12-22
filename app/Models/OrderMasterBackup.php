<?php

namespace App\Models;

/**
 * A deleted order (Archives page): order_master_backup has the columns of order_master, plus
 * archived_at / archived_by (when and by which admin it was deleted). Extends OrderMaster for its
 * labels and order number.
 */
class OrderMasterBackup extends OrderMaster
{
	protected $table = 'order_master_backup';
}
