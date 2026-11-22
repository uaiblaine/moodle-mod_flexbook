# RSQ_upgrade_no_migration: The upgrade creates the table and moves nothing into it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\reconciler_state::migrate_from_config();
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
