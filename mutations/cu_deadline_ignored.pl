# CU_deadline_ignored: The run carries on past its deadline between windows.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            return ($sweep->late)();
~;
    $to = q~            return false;
~;
}
s/\Q$from\E/$to/;
