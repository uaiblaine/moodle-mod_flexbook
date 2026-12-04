# ST10_delete_progress_editreport_capability_only: delete_progress lets a holder of :editreport delete anyone's progress on the capability alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $caneditreport = coursestaff::is_staff($context, 'mod/flexbook:editreport');~;
    $to = q~        $caneditreport = has_capability('mod/flexbook:editreport', $context);~;
}
s/\Q$from\E/$to/;
