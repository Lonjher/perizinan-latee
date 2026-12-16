<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $nis
 * @property string $birth_place
 * @property \DateTime $birth_date
 * @property int $formal_institution_class_id
 * @property int $area_id
 * @property string $room_number
 * @property string $parent_name
 * @property string $parent_phone_number
 * @property bool $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */

#[Fillable(['name', 'nis', 'birth_place', 'birth_date', 'formal_institution_class_id', 'area_id', 'room_number', 'parent_name', 'parent_phone_number', 'status'])]
class Santri extends Model
{
    //
}
