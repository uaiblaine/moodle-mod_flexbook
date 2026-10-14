# CC_no_grade_after_commit: Write no grade after a merge.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        util::push_grade_from_xp($cmid, $userid, $record->xp, array_sum($inputs['items']));
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
