# MKT_K_not_compliant: the provider stops implementing the plugin data provider.
BEGIN {
    $from = q~    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {~;
    $to = q~    \core_privacy\local\request\core_userlist_provider {~;
}
s/\Q$from\E/$to/;
