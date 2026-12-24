# W209_no_backfill: switching grading on grades nobody.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~\mod_flexbook\task\backfill_grades::queue((int) $moduleinstance->id);~;
    $to = q~$oldgrademax = 0;~;
}
s/\Q$from\E/$to/;
