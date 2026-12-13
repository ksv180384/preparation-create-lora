class ModelFailure(Exception):
    def __init__(self, code: str, retryable: bool = False, retry_after: int = 0):
        self.retry_after = retry_after
        self.code = code
        self.retryable = retryable
        super().__init__(code)
