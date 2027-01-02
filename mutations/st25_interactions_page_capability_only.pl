# ST25_interactions_page_capability_only: The interactions editor opens on :edit alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!coursestaff::is_staff($modulecontext, 'mod/flexbook:edit')) {~;
    $to = q~if (!has_capability('mod/flexbook:edit', $modulecontext)) {~;
}
s/\Q$from\E/$to/;
