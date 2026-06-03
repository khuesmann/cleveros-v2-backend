$tenant = \App\Models\Central\Tenant::find('ht');
$tenant->run(function () {
      \Illuminate\Support\Facades\DB::table('users')
          ->where('email', 'karimhuesmann@me.com')
          ->update(['password' => bcrypt('buubuu222')]);
  });