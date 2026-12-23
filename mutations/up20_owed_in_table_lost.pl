# UP20_owed_in_table_lost: the learners on the table's retry list are never graded.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $pairs[] = [(int) $row->cmid, (int) $row->userid];
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
