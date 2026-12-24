"""API Vercel tiruan untuk uji skrip deploy/vercel (workflow "Uji Vercel"). Hanya rute yang dipakai siapkan.sh."""
import json
import sys
from http.server import BaseHTTPRequestHandler, HTTPServer
from urllib.parse import urlparse

TOKEN = sys.argv[2] if len(sys.argv) > 2 else "tokenuji"
projects = {}
taken = {"dipakai-orang.vercel.app"}


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        sys.stderr.write("API %s %s\n" % (self.command, urlparse(self.path).path))

    def reply(self, code, body):
        data = json.dumps(body).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.end_headers()
        self.wfile.write(data)

    def body(self):
        size = int(self.headers.get("Content-Length") or 0)
        return json.loads(self.rfile.read(size) or b"null")

    def route(self):
        parts = urlparse(self.path).path.strip("/").split("/")
        if parts[0] == "_env":  # dipakai CLI tiruan untuk "vercel env pull"
            return self.reply(200, projects.get(parts[1], {}).get("env", {}))
        if self.headers.get("Authorization") != "Bearer " + TOKEN:
            return self.reply(403, {"error": "forbidden"})
        name = parts[2] if len(parts) > 2 else ""
        if self.command == "GET" and parts[:2] == ["v9", "projects"] and len(parts) == 3:
            return self.reply(200, {"name": name}) if name in projects else self.reply(404, {"error": "not_found"})
        if self.command == "POST" and parts == ["v11", "projects"]:
            data = self.body()
            projects[data["name"]] = {"env": {}, "domains": set()}
            return self.reply(200, {"name": data["name"]})
        if self.command == "POST" and parts[3:] == ["env"]:
            for row in self.body():
                projects[name]["env"][row["key"]] = row["value"]
            return self.reply(201, {"created": []})
        if self.command == "POST" and parts[3:] == ["domains"]:
            domain = self.body()["name"]
            if domain in taken or domain in projects[name]["domains"]:
                return self.reply(409, {"error": {"code": "domain_taken"}})
            projects[name]["domains"].add(domain)
            return self.reply(200, {"name": domain})
        if self.command == "GET" and parts[3:4] == ["domains"]:
            return self.reply(200, {}) if parts[4] in projects[name]["domains"] else self.reply(404, {})
        return self.reply(400, {"error": "rute tidak dikenal"})

    do_GET = do_POST = route


HTTPServer(("127.0.0.1", int(sys.argv[1])), Handler).serve_forever()
