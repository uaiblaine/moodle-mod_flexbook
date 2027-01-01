# UMD_withdrawal_ignores_editreport: Whoever may edit the report withdraws a completion only as a learner may.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (\mod_flexbook\local\coursestaff::is_staff(\context_module::instance($cm->id), 'mod/flexbook:editreport')) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
