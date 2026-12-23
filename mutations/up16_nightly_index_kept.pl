# UP16_nightly_index_kept: the upgrade leaves the index the nightly search walked.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $index = new xmldb_index('timecreatedid', XMLDB_INDEX_NOTUNIQUE, ['timecreated', 'id']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
