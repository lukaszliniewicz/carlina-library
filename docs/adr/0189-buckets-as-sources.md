# ADR-0189: A folder of a bucket as a source

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0183, ADR-0184, ADR-0185, ADR-0188

## Context

A bucket of S3-compatible storage holds files like the server of ADR-0185: slow to ask, away for a while at times,
bytes over HTTP. It differs in having no folders, one flat list of keys, and in needing an endpoint, a region and an
addressing style that a person setting it up may not know.

## Decision

1. **A source type `s3`.** Its configuration is the endpoint, region, bucket, addressing and folder. The credential,
   of kind `s3_key`, is `<access key>:<secret>`; the key is not configuration, so it can be replaced. Two sources
   overlap when endpoint and bucket are the same and one folder lies in the other, however they are addressed.
2. **One reader for files on another server.** The WebDAV and S3 clients implement
   `Free_Library_Remote_Source_Client`; `stat_file` and `stat_folder` keep a key `a` apart from the keys under `a/`,
   and a prefix is only ever listed.
3. **One list of keys.** The scan pages through the folder's keys, 1,000 to a request, and keeps the last key as its
   place, so it goes on with `start-after`. A listing that fails in any way writes nothing and the scan waits. Keys
   that cannot be paths are findings.
4. **The time of an upload is not observed.** The same bytes uploaded again keep their ETag and are no change. Where
   the ETag differs, as after an upload in parts, the file is read and its full hash decides.
5. **Connecting** takes the address, bucket, access key and secret, and finds the rest. The region is the one given,
   else read from the host names of [Amazon](https://docs.aws.amazon.com/AmazonS3/latest/userguide/VirtualHosting.html),
   [Backblaze](https://www.backblaze.com/docs/cloud-storage-call-the-s3-compatible-api),
   [Wasabi](https://docs.wasabi.com/docs/service-urls-for-wasabis-storage-regions),
   [Scaleway](https://www.scaleway.com/en/docs/object-storage/concepts/) and
   [Hetzner](https://docs.hetzner.com/storage/object-storage/getting-started/using-s3-api-tools), else `us-east-1`; a
   server that names another is asked once more. The bucket goes in the path first. It goes in front of the host where
   that is refused, as by
   [Alibaba](https://help.aliyun.com/zh/oss/how-to-handle-the-secondleveldomainforbidden-error-message-when-you-request-oss-resources),
   [Tencent](https://cloud.tencent.com/document/faq/436/102489) and
   [Tigris](https://www.tigrisdata.com/blog/virtual-hosted-urls/). An unknown key or a wrong secret is asked once.
6. **What is pasted** may lack `https://` and may carry the bucket, as a path or in front of the host. The host loses a
   leading `<bucket>.` only if two dots remain. Anything else after the host is refused.
7. **Storage that cannot send ranges or does not honour `If-Match` is refused.** An empty bucket cannot be tried and is
   accepted.

## Consequences

- A prefix without any key is a missing folder. A whole bucket that was emptied is an empty scan, after which the
  guard of ADR-0183 asks a person before anything is marked missing.
- A folder chooser reads at most five pages of a level and then says that there is more.
- The Library only reads. A key that can only list and read is enough, and is what the documentation recommends.

## Alternatives considered

- **Listing folder by folder** costs a request per folder and gains nothing over one list.
- **Keeping the upload time as part of a file's fingerprint** would read every file again after a bucket was copied
  over itself.
