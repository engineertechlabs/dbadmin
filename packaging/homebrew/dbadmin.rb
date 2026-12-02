class Dbadmin < Formula
  desc "Unified MariaDB/MySQL and PostgreSQL administration platform"
  homepage "https://github.com/engineertechlabs/dbadmin"
  url "https://github.com/engineertechlabs/dbadmin/archive/refs/tags/v1.0.0.tar.gz"
  sha256 "REPLACE_WITH_TARBALL_SHA256"
  license "GPL-2.0-only"

  depends_on "php"

  def install
    libexec.install Dir["*"]
    (bin/"dbadmin").write <<~EOS
      #!/bin/bash
      exec "#{Formula["php"].opt_bin}/php" "#{libexec}/bin/dbadmin" "$@"
    EOS
  end

  test do
    assert_match "Unified DB Admin CLI", shell_output("#{bin}/dbadmin help")
  end
end
