<?php return array(
    'root' => array(
        'name' => 'codexpert/cf7-submissions',
        'pretty_version' => 'v0.50',
        'version' => '0.50.0.0',
        'reference' => '055daf1d3cbdce14cdac342c1e36ea08748a0e94',
        'type' => 'wordpress-plugin',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => false,
    ),
    'versions' => array(
        'codexpert/cf7-submissions' => array(
            'pretty_version' => 'v0.50',
            'version' => '0.50.0.0',
            'reference' => '055daf1d3cbdce14cdac342c1e36ea08748a0e94',
            'type' => 'wordpress-plugin',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
        'codexpert/plugin' => array(
            'pretty_version' => 'dev-master',
            'version' => 'dev-master',
            'reference' => 'c9d2cfd3fd438f39cbe2472a98e189fe251b0c86',
            'type' => 'library',
            'install_path' => __DIR__ . '/../codexpert/plugin',
            'aliases' => array(
                0 => '9999999-dev',
            ),
            'dev_requirement' => false,
        ),
        'pluggable/marketing' => array(
            'pretty_version' => 'dev-master',
            'version' => 'dev-master',
            'reference' => '660bcf5e59a0deeb355139999d60a8bf9a3720fd',
            'type' => 'library',
            'install_path' => __DIR__ . '/../pluggable/marketing',
            'aliases' => array(
                0 => '9999999-dev',
            ),
            'dev_requirement' => false,
        ),
    ),
);
