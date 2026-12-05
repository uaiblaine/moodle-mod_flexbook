# ISD_source_capability_unchecked: the source activity of a paste is not asked for the edit capability: the
# course is entered as staff, and nothing more.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($sourcecontext, 'mod/flexbook:edit');~;
    $to = q~        if (!\mod_flexbook\local\coursestaff::enters(get_course($sourcecm->course))) {
            throw new \require_login_exception('Course is not available to this user');
        }~;
}
s/\Q$from\E/$to/;
