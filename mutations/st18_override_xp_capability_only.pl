# ST18_override_xp_capability_only: The XP override asks :editreport alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:editreport');~;
    $to = q~        require_capability('mod/flexbook:editreport', $context);~;
}
s/\Q$from\E/$to/;
