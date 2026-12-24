# W216_overview_every_group: the overview counts every group for a tutor of one.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~groups_get_activity_groupmode($this->cm) != SEPARATEGROUPS~;
    $to = q~true~;
}
s/\Q$from\E/$to/;
