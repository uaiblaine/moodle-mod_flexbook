# ISA_source_course_unchecked: the source course of a paste is not asked whether the caller may enter it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!\mod_flexbook\local\coursestaff::enters($sourcecourse)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
