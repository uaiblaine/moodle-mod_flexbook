# BF_pack_import_not_atomic: a failed pack import keeps the rows it had written.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $transaction->rollback($e);~;
    $to = q~            $transaction->allow_commit();
            throw $e;~;
}
s/\Q$from\E/$to/;
