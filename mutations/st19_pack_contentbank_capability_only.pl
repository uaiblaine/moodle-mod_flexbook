# ST19_pack_contentbank_capability_only: A pack file goes to the content bank on moodle/contentbank:access alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!\mod_flexbook\local\coursestaff::is_staff($context, 'moodle/contentbank:access')) {~;
    $to = q~        if (!has_capability('moodle/contentbank:access', $context)) {~;
}
s/\Q$from\E/$to/;
