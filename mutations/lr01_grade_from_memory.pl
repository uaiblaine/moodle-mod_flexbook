# LR01_grade_from_memory: a save writes the grade of the row it holds, not of the row stored.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~        )->graded;
        if ($graded) {
~;
    $to0 = q~        )->graded;
        self::push_grade_from_xp($cmid, $userid, $record->xp, array_sum($completionitems));
        if ($graded) {
~;
}
s/\Q$from0\E/$to0/;
