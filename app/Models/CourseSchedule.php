<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CourseSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'classroom_id',
        'course_name',
        'class_name',
        'teacher_name',
        'day_of_week',
        'type',
        'start_date',
        'end_date',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date'   => 'date:Y-m-d',
    ];

    public function classroom()
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    /**
     * 生效期間與 [$startDate, $endDate] 重疊的課程（只看課程自身的起訖日，與學期無關）。
     */
    public function scopeOverlapping($query, string $startDate, string $endDate)
    {
        return $query
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate);
    }

    /**
     * 指定日期是否在課程的生效期間內。
     */
    public function isActiveOn(string $date): bool
    {
        return $this->start_date !== null
            && $this->end_date !== null
            && $this->start_date->toDateString() <= $date
            && $this->end_date->toDateString() >= $date;
    }

    public function timeSlots()
    {
        return $this->belongsToMany(TimeSlot::class, 'course_schedule_time_slots')->orderBy('start_time');
    }
}
