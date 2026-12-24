# W218_overview_no_group_is_all: a tutor in no group counts everybody.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~empty($roles) || $this->groupids === []~;
    $to = q~empty($roles)~;
    $narrow = q~        if ($this->groupids !== null) {
            [$groupsql,~;
    $nobody = q~        if ($this->groupids) {
            [$groupsql,~;
}
s/\Q$from\E/$to/;
s/\Q$narrow\E/$nobody/;
