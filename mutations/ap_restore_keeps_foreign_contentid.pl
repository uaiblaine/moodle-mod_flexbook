# AP_restore_keeps_foreign_contentid: A content bank id nobody may use here is kept from the backup.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            return (int) $data->contentid;
        }
        return null;~;
    $to = q~            return (int) $data->contentid;
        }
        return (int) $data->contentid;~;
}
s/\Q$from\E/$to/;
