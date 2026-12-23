# UP19_index_drop_unguarded: the step fails on a site that never had the index, or has dropped it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
~;
    $to = q~        $dbman->drop_index($table, $index);
~;
}
s/\Q$from\E/$to/;
