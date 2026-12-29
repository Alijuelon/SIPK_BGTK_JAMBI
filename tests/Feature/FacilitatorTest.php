<?php
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

uses(TestCase::class, RefreshDatabase::class);

it('denies facilitator pages without session assignment', function () {
    $user = User::factory()->create();
    $activity = DB::table('activities')->insertGetId(['title'=>'A','type'=>'x','mode'=>'x','description'=>'x','location'=>'x','level'=>'x','region'=>'x','gtk_type'=>'x','starts_at'=>now(),'ends_at'=>now(),'registration_opens_at'=>now(),'registration_closes_at'=>now(),'quota'=>1,'required_documents'=>'[]','created_by'=>$user->id,'created_at'=>now(),'updated_at'=>now()]);
    $session = DB::table('class_sessions')->insertGetId(['activity_id'=>$activity,'title'=>'Sesi','starts_at'=>now(),'ends_at'=>now()->addHour(),'total_jp'=>2,'qr_secret_encrypted'=>'secret','created_at'=>now(),'updated_at'=>now()]);
    $this->actingAs($user)->get('/fasilitator/kelas/'.$activity)->assertForbidden();
    $this->actingAs($user)->get('/fasilitator/sesi/'.$session.'/materi')->assertForbidden();
});
