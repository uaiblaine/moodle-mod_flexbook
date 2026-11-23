# UMD_withdrawal_ignores_editreport: Whoever may edit the report withdraws a completion only as a learner may.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (has_capability('mod/flexbook:editreport', \context_module::instance($cm->id))) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
