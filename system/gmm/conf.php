<?php
// GMM multi-store settings. Isme passwords hain, kisi ko mat dikhao.
return array (
  'main_domain' => 'theworkmitra.estore.com',
  'main_hosts' => 
  array (
    0 => 'localhost',
    1 => '127.0.0.1',
  ),
  'scheme' => 'http',
  'local_mode' => true,
  'admin_dir' => 'controlpanel',
  'prefix' => 'oc_',
  'cache_ttl' => 30,
  'signups_per_hour' => 3,
  'mysql_bin' => 'mysql',
  'secret' => '6VyLdRFeetOWifXA5TYbUTdmlCOyFKb0AYQ0SGgDYXbELMEp',
  'master' => 
  array (
    'host' => 'localhost',
    'user' => 'gmm_user',
    'pass' => 'Gmm@12345',
    'db' => 'gmm4_master',
  ),
  'prov' => 
  array (
    'host' => 'localhost',
    'user' => 'gmm_prov',
    'pass' => '0q5Fy3IHzAcvXqLQ6Y9UFnvx',
  ),
  'main_db' => 
  array (
    'host' => 'localhost',
    'user' => 'gmm_user',
    'pass' => 'Gmm@12345',
    'name' => 'gmm4',
  ),
);
