# ISG_source_guest_readmits: the earlier rule, can_access_course() with active enrolments, which lets a lapsed
# editor back in as a temporary guest where the source course has a password-less guest method (K22).
BEGIN {
    $from = q~        if (!\mod_flexbook\local\coursestaff::enters($sourcecourse)) {~;
    $to = q~        if (!can_access_course($sourcecourse, null, '', true)) {~;
}
s/\Q$from\E/$to/;
