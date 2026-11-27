# Re-use the API client from tests/team/api (apihelpers.py)
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "api"))
