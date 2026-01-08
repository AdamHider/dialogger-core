<?php

namespace App\Models;

use CodeIgniter\Model;

class DialogModel extends Model
{
    protected $table            = 'dialogs';
    protected $primaryKey       = 'id';
    protected $allowedFields    = ['category_id', 'title', 'description', 'data'];
    protected $useTimestamps    = true; // CI4 сам заполнит created_at и updated_at

    public function applyFilters(array $filters)
    {
        if (!empty($filters['category_id'])) {
            $this->where('category_id', $filters['category_id']);
        }
        
        if (!empty($filters['search'])) {
            $this->like('title', $filters['search']);
        }

        return $this;
    }
}