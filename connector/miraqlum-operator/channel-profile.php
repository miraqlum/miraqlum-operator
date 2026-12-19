<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array(
    'version' => '1.3.41',
    'channel' => 'prod',
    'display_name' => 'MiraQlum Operator',
    'menu_label' => 'MiraQlum',
    'admin_slug' => 'miraqlum-wordpress-operator',
    'gateway_url' => 'https://mcp.miraqlum-operator.com',
    'option_connection' => 'miraqlum_prod_operator_connection',
    'option_replay_prefix' => 'miraqlum_prod_operator_connection_op_',
    'option_audit' => 'miraqlum_prod_operator_audit',
);
