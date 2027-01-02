# ST27_overview_capability_only: The course overview shows staff figures on :viewreport alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~coursestaff::is_staff($this->cm->context, 'mod/flexbook:viewreport')~;
    $to = q~has_capability('mod/flexbook:viewreport', $this->cm->context)~;
}
s/\Q$from\E/$to/;
