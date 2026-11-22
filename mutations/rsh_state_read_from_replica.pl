# RSH_state_read_from_replica: The state a run decides from is read past the primary.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $records = util::read_from_primary(function () use ($DB) {
            return $DB->get_records(self::TABLE, null, 'id', 'id, name, cmid, userid, value');
        }, self::TABLE);~;
    $to = q~        $records = $DB->get_records(self::TABLE, null, 'id', 'id, name, cmid, userid, value');~;
}
s/\Q$from\E/$to/;
