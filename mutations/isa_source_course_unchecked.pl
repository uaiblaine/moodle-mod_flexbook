# ISA_source_course_unchecked: the source course of a paste is not asked whether the caller may enter it: the
# capability alone, as before the staff rule.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($sourcecontext, 'mod/flexbook:edit');~;
    $to = q~        require_capability('mod/flexbook:edit', $sourcecontext);~;
}
s/\Q$from\E/$to/;
