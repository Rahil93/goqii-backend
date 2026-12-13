<?php
declare(strict_types=1);

namespace App\Database\Type;

use Cake\Database\Type\DateType;

/**
 * Date type that marshals request data in DD-MM-YYYY format.
 *
 * Database values stay Y-m-d; only parsing of user input changes.
 * Registered as `date_dmy` in config/bootstrap.php.
 */
class DmyDateType extends DateType
{
    /**
     * @var array<string>
     */
    protected array $_marshalFormats = [
        'd-m-Y',
    ];
}
