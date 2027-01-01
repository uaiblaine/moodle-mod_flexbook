# LOWD_get_data_keeps_posted_id: get_data() hands back the posted id.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $data->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
