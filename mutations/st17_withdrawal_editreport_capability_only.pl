# ST17_withdrawal_editreport_capability_only: A holder of :editreport withdraws any completion on the capability alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (\mod_flexbook\local\coursestaff::is_staff(\context_module::instance($cm->id), 'mod/flexbook:editreport')) {~;
    $to = q~        if (has_capability('mod/flexbook:editreport', \context_module::instance($cm->id))) {~;
}
s/\Q$from\E/$to/;
