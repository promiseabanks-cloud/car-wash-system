<?php
$_SERVER['HTTP_HOST']='admin.1904solutions.com';$_SERVER['REQUEST_URI']='/';
require '/tmp/wpl/wp/wp-load.php';
do_action('init');
$roles=['mgr'=>['c1904_kitchen','cafe','cafe'],'cwm'=>['c1904_manager','','carwash'],'adm'=>['c1904_admin','carwash','carwash'],'buyer'=>['c1904_hr','buyer','both'],'acct'=>['c1904_accountant','accounts','both'],'ceo'=>['c1904_ceo','','both'],'ctl'=>['c1904_control','','both'],'cfo'=>['c1904_cfo','','both']];
foreach($roles as $n=>[$r,$g,$u]){$id=username_exists($n)?:wp_insert_user(['user_login'=>$n,'user_pass'=>'pw','user_email'=>"$n@x.test",'display_name'=>ucfirst($n)]);add_user_to_blog(3,$id,$r);update_user_meta($id,'c1904_unit',$u);if($g)update_option('fv_job_'.$id,$g);}
global $wpdb;print_r($wpdb->get_col("show tables like '%1904%rq%'"));echo get_current_blog_id(),' ',c1904_is_staff_site()?'staff':'','; modules err ',json_encode(get_site_option('c1904_modules_err')),"\n";
echo c1904_table('rq'),' ',count(c1904_expense_categories()),' ready:',json_encode(fv_team()),"\n";
