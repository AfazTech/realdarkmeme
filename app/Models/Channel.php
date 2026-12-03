<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Channel extends Model
{
 protected $fillable=['peer_id','label','enabled','access_status','access_checked_at','removed_at'];
 protected function casts(): array { return ['enabled'=>'boolean','access_checked_at'=>'datetime','removed_at'=>'datetime']; }
 public function videos(): HasMany { return $this->hasMany(Video::class); }
}
