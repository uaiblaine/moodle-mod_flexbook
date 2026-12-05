# ST11_report_page_capability_only: The report page service asks :viewreport alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:viewreport');~;
    $to = q~        require_capability('mod/flexbook:viewreport', $context);~;
}
s/\Q$from\E/$to/;
