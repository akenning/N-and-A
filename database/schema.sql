SET NAMES utf8mb4;

DROP TABLE IF EXISTS issue_decisions;

CREATE TABLE IF NOT EXISTS issues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  issue_code VARCHAR(50) NOT NULL,
  title VARCHAR(255) NOT NULL,
  summary TEXT,
  status VARCHAR(50) DEFAULT 'investigating',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_issue_code (issue_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_queries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  issue_id INT NOT NULL,
  query_text TEXT NOT NULL,
  source VARCHAR(50) DEFAULT 'openalex',
  status VARCHAR(50) DEFAULT 'draft',
  search_intent TEXT,
  result_count INT DEFAULT NULL,
  executed_at DATETIME DEFAULT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_search_queries_issue_id (issue_id),
  CONSTRAINT fk_search_queries_issue
    FOREIGN KEY (issue_id) REFERENCES issues(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS papers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  external_source VARCHAR(50) DEFAULT 'openalex',
  external_id VARCHAR(100) NOT NULL,
  doi VARCHAR(255),
  title TEXT NOT NULL,
  abstract MEDIUMTEXT,
  authors_text TEXT,
  publication_year INT,
  venue_name TEXT,
  cited_by_count INT DEFAULT 0,
  url TEXT,
  pdf_url TEXT,
  raw_json MEDIUMTEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_external_paper (external_source, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evidence_candidates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  issue_id INT NOT NULL,
  paper_id INT NOT NULL,
  search_query_id INT DEFAULT NULL,
  classification VARCHAR(50) DEFAULT 'pending',
  reason TEXT,
  suggested_use TEXT,
  confidence INT DEFAULT NULL,
  pi_status VARCHAR(50) DEFAULT 'pending',
  pi_note TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_evidence_issue_id (issue_id),
  INDEX idx_evidence_paper_id (paper_id),
  INDEX idx_evidence_query_id (search_query_id),
  INDEX idx_evidence_pi_status (pi_status),
  UNIQUE KEY unique_issue_paper_query (issue_id, paper_id, search_query_id),
  CONSTRAINT fk_evidence_issue
    FOREIGN KEY (issue_id) REFERENCES issues(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_evidence_paper
    FOREIGN KEY (paper_id) REFERENCES papers(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_evidence_query
    FOREIGN KEY (search_query_id) REFERENCES search_queries(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO issues (issue_code, title, summary, status)
VALUES (
  'ISSUE-001',
  'AI Tutor研究との差分が不明確',
  '既存のAI Tutor研究と何を共有し、どこで分岐するのかがAbstractだけでは不明確。',
  'investigating'
)
ON DUPLICATE KEY UPDATE
  title = VALUES(title),
  summary = VALUES(summary),
  status = VALUES(status);
