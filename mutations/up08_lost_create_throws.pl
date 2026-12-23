# UP08_lost_create_throws: the request that lost the race fails.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        } catch (\dml_write_exception $e) {
            $record = self::read_progress_from_primary($cmid, $userid);
            if (!$record) {~;
    $to = q~        } catch (\dml_write_exception $e) {
            throw $e;
            $record = self::read_progress_from_primary($cmid, $userid);
            if (!$record) {~;
}
s/\Q$from\E/$to/;
