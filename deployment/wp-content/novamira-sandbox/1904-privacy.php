<?php
/**
 * 1904 dynamic response protections. Does not modify static assets or access roles.
 */
defined('ABSPATH') || exit;
function sol1904_private_response(){
    return in_array(strtolower((string) wp_parse_url(home_url('/'),PHP_URL_HOST)),[
        'app.1904solutions.com','admin.1904solutions.com','clock.1904solutions.com'
    ],true) || is_user_logged_in() || is_admin() || did_action('login_init');
}
function sol1904_protect_page(){
    if(headers_sent())return;
    // Add a second policy so an existing, stricter policy is retained.
    header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'",false);
    header('X-Content-Type-Options: nosniff');
    if(!sol1904_private_response())return;
    header('Cache-Control: private, no-store, no-cache, max-age=0, must-revalidate');
    header('CDN-Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, noarchive');
}
add_action('send_headers','sol1904_protect_page',100);
add_action('login_init','sol1904_protect_page',100);
add_action('admin_init','sol1904_protect_page',100);
add_filter('rest_post_dispatch',function($response,$server,$request){
    if(!($response instanceof WP_REST_Response))return $response;
    if(strpos($request->get_route(),'/c1904/')===0 || sol1904_private_response()){
        $response->header('Cache-Control','private, no-store, no-cache, max-age=0, must-revalidate');
        $response->header('CDN-Cache-Control','no-store');
        $response->header('Referrer-Policy','no-referrer');
        $response->header('X-Robots-Tag','noindex, noarchive');
        $response->header('X-Content-Type-Options','nosniff');
    }
    return $response;
},999,3);
