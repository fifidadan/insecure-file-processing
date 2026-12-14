# Zip Slip demo outline

1. Show the extraction directory on a diagram and explain why file names inside a ZIP must be treated as untrusted input. Attribute the static review to the commit linked in the report.
2. Show the path validation and the check that the resolved destination belongs to the extraction directory in `src/entry-path.js`. Run `node --test test/entry-path.test.js` and show the output for the rejection tests.
3. Open the local lab and select `fixtures/normal.zip`. Show the two file names returned by the application. If recording the Docker run, use `docker compose exec zip-slip ls -R /app/data` to show the nested text file and the binary file.
4. Close with the verified results. The path validator rejects unsafe destinations, and a normal archive still extracts with its content intact. Cite the tested version and record the report and video links in the team submission.
