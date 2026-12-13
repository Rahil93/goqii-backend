<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\Chronos\ChronosDate;
use Cake\ORM\Entity;

class Task extends Entity
{
    protected array $_accessible = [
        '*' => false,
        'title' => true,
        'description' => true,
        'status' => true,
        'priority' => true,
        'due_date' => true,
        'owner_id' => true,
    ];
    /**
     * Serialize due_date as DD-MM-YYYY, matching the accepted input format.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = parent::jsonSerialize();
        if (($data['due_date'] ?? null) instanceof ChronosDate) {
            $data['due_date'] = $data['due_date']->format('d-m-Y');
        }

        return $data;
    }
}
