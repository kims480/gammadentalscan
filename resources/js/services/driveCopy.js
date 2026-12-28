import ServicesConst from "@/services/ServicesConst";
import { Uploads, apiMessage } from "@/services/uploads";
import { createTask, enqueue, taskFor, resume } from "@/services/uploadManager";

/**
 * "Copy to Google Drive": the browser reads a stored result file from its own storage (hosting server, Amazon S3, on-premises or
 * clinic file server) in 2 MB pieces and sends it to Google Drive with the signed-in person's Google account. The original is kept.
 * The engine (uploadManager.js) does the work, so leaving the page never stops it.
 */
const quiet = { localLoading: true, silent: true };

const TYPES = { jpg: "image/jpeg", jpeg: "image/jpeg", png: "image/png", gif: "image/gif", webp: "image/webp", pdf: "application/pdf", dcm: "application/dicom", mp4: "video/mp4", zip: "application/zip" };
export const typeOf = (name) => TYPES[String(name || "").split(".").pop().toLowerCase()] || "application/octet-stream";

/** a fresh signed address + the size of the stored file */
export const getSource = (resultId) => ServicesConst.myApiClient.get("results/" + resultId + "/source", quiet).then((r) => r.data);

/** the file the engine reads from: not a local File but a remote object */
export function remoteSource(resultId, name, src) {
  const file = {
    remote: true,
    id: resultId,
    name,
    size: Number(src.size),
    type: typeOf(name),
    url: src.url,
    getUrl: () => file.url,
    // the signed address expired (long copies): ask the server for a new one
    refreshUrl: () =>
      getSource(resultId).then((d) => {
        file.url = d.url;
        return d.url;
      }),
  };
  return file;
}

/**
 * Start (or restart) a copy. `f` is the file as the request page lists it; `job` is an earlier monitor job of the same copy
 * (Retry) - without one a new job is made. `folder` is the request's Drive folder ({id, name, base}).
 * Returns the task, or null when the copy is already running here.
 */
export async function startCopy({ f, requestId, folder, job, where, onDone }) {
  if (job) {
    const running = taskFor(job.id);
    if (running) {
      resume(running);
      return running;
    }
  }
  let src;
  try {
    src = await getSource(f.id);
  } catch (e) {
    throw new Error(apiMessage(e, "Could not reach the stored file."));
  }
  let myJob = job || null;
  if (myJob) {
    await Uploads.retry(myJob.id).catch(() => {});
  } else {
    const jobs = await Uploads.create(requestId, "gdrive", [{ name: f.file_name, size: Number(src.size), type: typeOf(f.file_name) }], { scan_result_id: f.id });
    myJob = jobs[0] || null;
  }
  const task = createTask({
    job: myJob,
    requestId,
    storage: "gdrive",
    file: remoteSource(f.id, f.file_name, src),
    label: "Google Drive",
    folderId: folder.id,
    where: where || (folder.base ? folder.base + " > " + folder.name : "Google Drive"),
    copyOf: f.id,
    copyStorage: src.storage,
    resume: !!job,
    onDone,
  });
  enqueue(task);
  return task;
}

/** a copy that was stopped (page reloaded, failed) continues from the monitor while this computer still holds its Drive session */
export async function continueCopy(job, folderId, onDone) {
  const running = taskFor(job.id);
  if (running) {
    resume(running);
    return running;
  }
  const src = await getSource(job.scan_result_id);
  await Uploads.retry(job.id).catch(() => {});
  const task = createTask({
    job,
    requestId: job.scan_request_id,
    storage: "gdrive",
    file: remoteSource(job.scan_result_id, job.file_name, src),
    label: "Google Drive",
    folderId,
    where: "Google Drive",
    copyOf: job.scan_result_id,
    copyStorage: src.storage,
    resume: true,
    onDone,
  });
  enqueue(task);
  return task;
}
