# CL6_upgrade_step_skips_cleanup: the upgrade step reaches its savepoint without removing the orphaned rows.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\course_configuration::delete_orphaned();
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
