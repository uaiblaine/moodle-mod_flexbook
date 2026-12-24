# W218_overview_no_group_is_all: a tutor in no group counts everybody.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$this->groupids ? count_enrolled_users($cm->context, '', $this->groupids) : 0~;
    $to = q~count_enrolled_users($cm->context, '', $this->groupids)~;
}
s/\Q$from\E/$to/;
