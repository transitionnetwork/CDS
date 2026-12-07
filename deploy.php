<?php
namespace Deployer;

require 'recipe/common.php';


set('keep_releases', 4);
// Start editable

set('repository', 'git@github.com:transitionnetwork/CDS.git');

set('ssh_type', 'native');
set('ssh_multiplexing', true);
set('site_url', 'https://maps.transitionnetwork.org');

// End editable

// Do not modify anything under this line unless you know what you're doing

import('hosts.yml');

task('deploy:build', function() {
  $do_build = askConfirmation('Run build?', false);
  if( $do_build ) { runLocally('npm run build'); }
})->desc('Create dist folder');

task('deploy:upload_dist', function() {
  upload('dist', '{{release_path}}');
})->desc('Upload dist folder to server');

task('deploy:theme_composer', function() {
  cd('{{release_path}}');
  run('composer install');
})->desc('Remote composer install');

// The web PHP workers' OPcache keys files on the `current` symlink path, so after a
// release swap it can keep serving old compiled files (e.g. 2026-12-07: the maps site kept
// running the old get-markers.php after a deploy, with no error logged).
// WP-CLI runs in its own process and can't clear it, and an OLS reload doesn't
// either, so hit a throwaway script over HTTP a few times to reach several workers.
task('deploy:opcache_reset', function () {
  $file = 'tn-opc-' . bin2hex(random_bytes(8)) . '.php';
  run("echo '<?php if (function_exists(\"opcache_reset\")) opcache_reset(); clearstatcache(true); echo \"ok\";' > ~/public_html/$file");
  try {
    for ($i = 0; $i < 8; $i++) {
      run("curl -s -m 10 '{{site_url}}/$file?$i' || true");
    }
  } finally {
    run("rm -f ~/public_html/$file");
  }
})->desc('Clear PHP OPcache in the web workers');

task('deploy:smoke_test', function () {
  $code = run("curl -s -o /dev/null -w '%{http_code}' -m 20 '{{site_url}}/?deploy-check='\$(date +%s)");
  if ($code !== '200') {
    warning("Homepage returned HTTP $code after deploy — check ~/php-error.log");
  } else {
    info('Homepage returned 200');
  }
})->desc('Check the homepage responds after deploy');

task('deploy:cache_flush', function () {
  run('wp --path=$HOME/public_html cache flush || true');
  run('wp --path=$HOME/public_html litespeed-purge all || true');
})->desc('Flush WP object cache and LiteSpeed page cache');

task('deploy', [
  'deploy:setup',
  'deploy:lock',
  'deploy:build',
  'deploy:release',
  'deploy:update_code',
  'deploy:upload_dist',
  'deploy:theme_composer',
  'deploy:symlink',
  'deploy:opcache_reset',
  'deploy:cache_flush',
  'deploy:smoke_test',
  'deploy:unlock',
  'deploy:cleanup',
])->desc('Executing Deploy task');


after('deploy:failed', 'deploy:unlock');
