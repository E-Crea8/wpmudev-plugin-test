import {
  createRoot,
  render,
  StrictMode,
  useState,
  useEffect,
  createInterpolateElement,
} from "@wordpress/element";
import { Button, TextControl, Spinner } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import apiFetch from "@wordpress/api-fetch";
import toast, { Toaster } from "react-hot-toast";

import "./scss/style.scss";

const domElement = document.getElementById(
  window.wpmudevDriveTest.dom_element_id
);

const WPMUDEV_DriveTest = () => {
  const [isAuthenticated, setIsAuthenticated] = useState(
    window.wpmudevDriveTest.authStatus || false
  );
  const [hasCredentials, setHasCredentials] = useState(
    window.wpmudevDriveTest.hasCredentials || false
  );
  const [showCredentials, setShowCredentials] = useState(
    !window.wpmudevDriveTest.hasCredentials
  );
  const [isLoading, setIsLoading] = useState(false);
  const [files, setFiles] = useState([]);
  const [uploadFile, setUploadFile] = useState(null);
  const [folderName, setFolderName] = useState("");
  const [uploadProgress, setUploadProgress] = useState(0);
  const [credentials, setCredentials] = useState({
    clientId: "",
    clientSecret: "",
  });

  // Load files when authenticated
  useEffect(() => {
    if (isAuthenticated) {
      loadFiles();
    }
  }, [isAuthenticated]);

  // Check for auth success parameter in URL
  useEffect(() => {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get("auth") === "success") {
      toast.success(
        __(
          "Successfully authenticated with Google Drive!",
          "wpmudev-plugin-test"
        )
      );
      setIsAuthenticated(true);
      // Clean up URL
      window.history.replaceState(
        {},
        document.title,
        window.location.pathname + "?page=wpmudev_plugintest_drive"
      );
    } else if (urlParams.get("auth") === "error") {
      toast.error(
        __("Authentication failed. Please try again.", "wpmudev-plugin-test")
      );
    }
  }, []);

  /**
   * Save Google OAuth credentials.
   */
  const handleSaveCredentials = async () => {
    // Validate inputs
    if (!credentials.clientId.trim() || !credentials.clientSecret.trim()) {
      toast.error(
        __(
          "Please enter both Client ID and Client Secret.",
          "wpmudev-plugin-test"
        )
      );
      return;
    }

    setIsLoading(true);

    try {
      const response = await apiFetch({
        path: "/wpmudev/v1/drive/save-credentials",
        method: "POST",
        data: {
          client_id: credentials.clientId.trim(),
          client_secret: credentials.clientSecret.trim(),
        },
      });

      if (response.success) {
        toast.success(
          __("Credentials saved successfully!", "wpmudev-plugin-test")
        );
        setHasCredentials(true);
        setShowCredentials(false);
      } else {
        toast.error(
          __(
            "Failed to save credentials. Please try again.",
            "wpmudev-plugin-test"
          )
        );
      }
    } catch (error) {
      toast.error(
        error.message ||
          __(
            "An error occurred while saving credentials.",
            "wpmudev-plugin-test"
          )
      );
    } finally {
      setIsLoading(false);
    }
  };

  /**
   * Start Google OAuth authentication flow.
   */
  const handleAuth = async () => {
    setIsLoading(true);

    try {
      const response = await apiFetch({
        path: "/wpmudev/v1/drive/auth",
        method: "POST",
      });

      if (response.auth_url) {
        // Redirect to Google OAuth page
        window.location.href = response.auth_url;
      } else {
        toast.error(
          __("Failed to generate authentication URL.", "wpmudev-plugin-test")
        );
        setIsLoading(false);
      }
    } catch (error) {
      toast.error(
        error.message ||
          __("An error occurred during authentication.", "wpmudev-plugin-test")
      );
      setIsLoading(false);
    }
  };

  /**
   * Load files from Google Drive.
   */
  const loadFiles = async () => {
    setIsLoading(true);

    try {
      const response = await apiFetch({
        path: "/wpmudev/v1/drive/files",
        method: "GET",
      });

      if (response.success && response.files) {
        setFiles(response.files);
      } else {
        setFiles([]);
      }
    } catch (error) {
      toast.error(
        error.message ||
          __("Failed to load files from Google Drive.", "wpmudev-plugin-test")
      );
      setFiles([]);
    } finally {
      setIsLoading(false);
    }
  };

  /**
   * Upload file to Google Drive.
   */
  const handleUpload = async () => {
    if (!uploadFile) {
      toast.error(__("Please select a file to upload.", "wpmudev-plugin-test"));
      return;
    }

    // Validate file size (max 100MB)
    const maxSize = 100 * 1024 * 1024; // 100MB
    if (uploadFile.size > maxSize) {
      toast.error(
        __("File is too large. Maximum size is 100MB.", "wpmudev-plugin-test")
      );
      return;
    }

    setIsLoading(true);
    setUploadProgress(0);

    try {
      const formData = new FormData();
      formData.append("file", uploadFile);

      // Use XMLHttpRequest for progress tracking
      const xhr = new XMLHttpRequest();

      xhr.upload.addEventListener("progress", (e) => {
        if (e.lengthComputable) {
          const percentComplete = Math.round((e.loaded / e.total) * 100);
          setUploadProgress(percentComplete);
        }
      });

      const uploadPromise = new Promise((resolve, reject) => {
        xhr.addEventListener("load", () => {
          if (xhr.status >= 200 && xhr.status < 300) {
            resolve(JSON.parse(xhr.responseText));
          } else {
            reject(new Error(__("Upload failed", "wpmudev-plugin-test")));
          }
        });
        xhr.addEventListener("error", () =>
          reject(new Error(__("Network error", "wpmudev-plugin-test")))
        );
      });

      xhr.open("POST", window.wpApiSettings.root + "wpmudev/v1/drive/upload");
      xhr.setRequestHeader("X-WP-Nonce", window.wpmudevDriveTest.nonce);
      xhr.send(formData);

      const response = await uploadPromise;

      if (response.success) {
        toast.success(__("File uploaded successfully!", "wpmudev-plugin-test"));
        setUploadFile(null);
        setUploadProgress(0);
        // Reset file input
        const fileInput = document.querySelector(".drive-file-input");
        if (fileInput) fileInput.value = "";
        // Refresh file list
        await loadFiles();
      } else {
        toast.error(__("Failed to upload file.", "wpmudev-plugin-test"));
      }
    } catch (error) {
      toast.error(
        error.message ||
          __("An error occurred during upload.", "wpmudev-plugin-test")
      );
    } finally {
      setIsLoading(false);
      setUploadProgress(0);
    }
  };

  /**
   * Download file from Google Drive.
   */
  const handleDownload = async (fileId, fileName) => {
    if (!fileId) {
      toast.error(__("Invalid file ID.", "wpmudev-plugin-test"));
      return;
    }

    try {
      const response = await apiFetch({
        path: `/wpmudev/v1/drive/download?file_id=${fileId}`,
        method: "GET",
      });

      if (response.success && response.content) {
        // Decode base64 content
        const byteCharacters = atob(response.content);
        const byteNumbers = new Array(byteCharacters.length);
        for (let i = 0; i < byteCharacters.length; i++) {
          byteNumbers[i] = byteCharacters.charCodeAt(i);
        }
        const byteArray = new Uint8Array(byteNumbers);
        const blob = new Blob([byteArray], {
          type: response.mimeType || "application/octet-stream",
        });

        // Create download link
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = fileName || response.filename || "download";
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.URL.revokeObjectURL(url);

        toast.success(
          __("File downloaded successfully!", "wpmudev-plugin-test")
        );
      } else {
        toast.error(__("Failed to download file.", "wpmudev-plugin-test"));
      }
    } catch (error) {
      toast.error(
        error.message ||
          __("An error occurred during download.", "wpmudev-plugin-test")
      );
    }
  };

  /**
   * Create folder in Google Drive.
   */
  const handleCreateFolder = async () => {
    if (!folderName.trim()) {
      toast.error(__("Please enter a folder name.", "wpmudev-plugin-test"));
      return;
    }

    setIsLoading(true);

    try {
      const response = await apiFetch({
        path: "/wpmudev/v1/drive/create-folder",
        method: "POST",
        data: {
          name: folderName.trim(),
        },
      });

      if (response.success) {
        toast.success(
          __("Folder created successfully!", "wpmudev-plugin-test")
        );
        setFolderName("");
        // Refresh file list
        await loadFiles();
      } else {
        toast.error(__("Failed to create folder.", "wpmudev-plugin-test"));
      }
    } catch (error) {
      toast.error(
        error.message ||
          __("An error occurred while creating folder.", "wpmudev-plugin-test")
      );
    } finally {
      setIsLoading(false);
    }
  };

  /**
   * Helper function to format file size.
   */
  const formatFileSize = (bytes) => {
    if (!bytes) return __("N/A", "wpmudev-plugin-test");
    if (bytes === 0) return "0 Bytes";
    const k = 1024;
    const sizes = [
      __("Bytes", "wpmudev-plugin-test"),
      __("KB", "wpmudev-plugin-test"),
      __("MB", "wpmudev-plugin-test"),
      __("GB", "wpmudev-plugin-test"),
    ];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return Math.round((bytes / Math.pow(k, i)) * 100) / 100 + " " + sizes[i];
  };

  /**
   * Helper function to determine if mime type is a folder.
   */
  const isFolder = (mimeType) => {
    return mimeType === "application/vnd.google-apps.folder";
  };

  return (
    <>
      <Toaster
        position="top-right"
        toastOptions={{
          duration: 4000,
          style: {
            background: "#fff",
            color: "#1e1e1e",
            padding: "16px",
            borderRadius: "8px",
            boxShadow: "0 4px 12px rgba(0, 0, 0, 0.15)",
            fontWeight: "500",
          },
          success: {
            iconTheme: {
              primary: "#00a32a",
              secondary: "#fff",
            },
            style: {
              border: "1px solid #00a32a",
            },
          },
          error: {
            iconTheme: {
              primary: "#d63638",
              secondary: "#fff",
            },
            style: {
              border: "1px solid #d63638",
            },
          },
        }}
      />

      <div className="sui-header">
        <h1 className="sui-header-title">
          {__("Google Drive Test", "wpmudev-plugin-test")}
        </h1>
        <p className="sui-description">
          {__(
            "Test Google Drive API integration for applicant assessment",
            "wpmudev-plugin-test"
          )}
        </p>
      </div>

      {showCredentials ? (
        <div className="sui-box">
          <div className="sui-box-header">
            <h2 className="sui-box-title">
              {__("Set Google Drive Credentials", "wpmudev-plugin-test")}
            </h2>
          </div>
          <div className="sui-box-body">
            <div className="sui-box-settings-row">
              <TextControl
                help={createInterpolateElement(
                  __(
                    "You can get Client ID from <a>Google Cloud Console</a>. Make sure to enable Google Drive API.",
                    "wpmudev-plugin-test"
                  ),
                  {
                    a: (
                      <a
                        href="https://console.cloud.google.com/apis/credentials"
                        target="_blank"
                        rel="noopener noreferrer"
                      />
                    ),
                  }
                )}
                label={__("Client ID", "wpmudev-plugin-test")}
                value={credentials.clientId}
                onChange={(value) =>
                  setCredentials({ ...credentials, clientId: value })
                }
              />
            </div>

            <div className="sui-box-settings-row">
              <TextControl
                help={createInterpolateElement(
                  __(
                    "You can get Client Secret from <a>Google Cloud Console</a>.",
                    "wpmudev-plugin-test"
                  ),
                  {
                    a: (
                      <a
                        href="https://console.cloud.google.com/apis/credentials"
                        target="_blank"
                        rel="noopener noreferrer"
                      />
                    ),
                  }
                )}
                label={__("Client Secret", "wpmudev-plugin-test")}
                value={credentials.clientSecret}
                onChange={(value) =>
                  setCredentials({ ...credentials, clientSecret: value })
                }
                type="password"
              />
            </div>

            <div className="sui-box-settings-row">
              <p>
                {__("Please use this URL ", "wpmudev-plugin-test")}
                <em>{window.wpmudevDriveTest.redirectUri}</em>
                {__(" in your Google API's ", "wpmudev-plugin-test")}
                <strong>
                  {__("Authorized redirect URIs", "wpmudev-plugin-test")}
                </strong>
                {__(" field.", "wpmudev-plugin-test")}
              </p>
            </div>

            <div className="sui-box-settings-row">
              <p>
                <strong>
                  {__(
                    "Required scopes for Google Drive API:",
                    "wpmudev-plugin-test"
                  )}
                </strong>
              </p>
              <ul>
                <li>https://www.googleapis.com/auth/drive.file</li>
                <li>https://www.googleapis.com/auth/drive.readonly</li>
              </ul>
            </div>
          </div>
          <div className="sui-box-footer">
            <div className="sui-actions-right">
              <Button
                variant="primary"
                onClick={handleSaveCredentials}
                disabled={
                  isLoading ||
                  !credentials.clientId.trim() ||
                  !credentials.clientSecret.trim()
                }
              >
                {isLoading ? (
                  <Spinner />
                ) : (
                  __("Save Credentials", "wpmudev-plugin-test")
                )}
              </Button>
            </div>
          </div>
        </div>
      ) : !isAuthenticated ? (
        <div className="sui-box">
          <div className="sui-box-header">
            <h2 className="sui-box-title">
              {__("Authenticate with Google Drive", "wpmudev-plugin-test")}
            </h2>
          </div>
          <div className="sui-box-body">
            <div className="sui-box-settings-row">
              <p>
                {__(
                  "Please authenticate with Google Drive to proceed with the test.",
                  "wpmudev-plugin-test"
                )}
              </p>
              <p>
                <strong>
                  {__(
                    "This test will require the following permissions:",
                    "wpmudev-plugin-test"
                  )}
                </strong>
              </p>
              <ul>
                <li>
                  {__(
                    "View and manage Google Drive files",
                    "wpmudev-plugin-test"
                  )}
                </li>
                <li>
                  {__("Upload new files to Drive", "wpmudev-plugin-test")}
                </li>
                <li>{__("Create folders in Drive", "wpmudev-plugin-test")}</li>
              </ul>
            </div>
          </div>
          <div className="sui-box-footer">
            <div className="sui-actions-left">
              <Button
                variant="secondary"
                onClick={() => setShowCredentials(true)}
              >
                {__("Change Credentials", "wpmudev-plugin-test")}
              </Button>
            </div>
            <div className="sui-actions-right">
              <Button
                variant="primary"
                onClick={handleAuth}
                disabled={isLoading}
              >
                {isLoading ? (
                  <Spinner />
                ) : (
                  __("Authenticate with Google Drive", "wpmudev-plugin-test")
                )}
              </Button>
            </div>
          </div>
        </div>
      ) : (
        <>
          {/* File Upload Section */}
          <div className="sui-box">
            <div className="sui-box-header">
              <h2 className="sui-box-title">
                {__("Upload File to Drive", "wpmudev-plugin-test")}
              </h2>
            </div>
            <div className="sui-box-body">
              <div className="sui-box-settings-row">
                <label htmlFor="drive-file-input">
                  {__("Select File", "wpmudev-plugin-test")}
                </label>
                <input
                  id="drive-file-input"
                  type="file"
                  onChange={(e) => setUploadFile(e.target.files[0])}
                  className="drive-file-input"
                />
                {uploadFile && (
                  <p>
                    <strong>{__("Selected:", "wpmudev-plugin-test")}</strong>{" "}
                    {uploadFile.name}({formatFileSize(uploadFile.size)})
                  </p>
                )}
                {uploadProgress > 0 && uploadProgress < 100 && (
                  <div className="upload-progress">
                    <div
                      className="progress-bar"
                      style={{ width: `${uploadProgress}%` }}
                    >
                      {uploadProgress}%
                    </div>
                  </div>
                )}
              </div>
            </div>
            <div className="sui-box-footer">
              <div className="sui-actions-right">
                <Button
                  variant="primary"
                  onClick={handleUpload}
                  disabled={isLoading || !uploadFile}
                >
                  {isLoading ? (
                    <Spinner />
                  ) : (
                    __("Upload to Drive", "wpmudev-plugin-test")
                  )}
                </Button>
              </div>
            </div>
          </div>

          {/* Create Folder Section */}
          <div className="sui-box">
            <div className="sui-box-header">
              <h2 className="sui-box-title">
                {__("Create New Folder", "wpmudev-plugin-test")}
              </h2>
            </div>
            <div className="sui-box-body">
              <div className="sui-box-settings-row">
                <TextControl
                  label={__("Folder Name", "wpmudev-plugin-test")}
                  value={folderName}
                  onChange={setFolderName}
                  placeholder={__("Enter folder name", "wpmudev-plugin-test")}
                />
              </div>
            </div>
            <div className="sui-box-footer">
              <div className="sui-actions-right">
                <Button
                  variant="secondary"
                  onClick={handleCreateFolder}
                  disabled={isLoading || !folderName.trim()}
                >
                  {isLoading ? (
                    <Spinner />
                  ) : (
                    __("Create Folder", "wpmudev-plugin-test")
                  )}
                </Button>
              </div>
            </div>
          </div>

          {/* Files List Section */}
          <div className="sui-box">
            <div className="sui-box-header">
              <h2 className="sui-box-title">
                {__("Your Drive Files", "wpmudev-plugin-test")}
              </h2>
              <div className="sui-actions-right">
                <Button
                  variant="secondary"
                  onClick={loadFiles}
                  disabled={isLoading}
                >
                  {isLoading ? (
                    <Spinner />
                  ) : (
                    __("Refresh Files", "wpmudev-plugin-test")
                  )}
                </Button>
              </div>
            </div>
            <div className="sui-box-body">
              {isLoading ? (
                <div className="drive-loading">
                  <Spinner />
                  <p>{__("Loading files...", "wpmudev-plugin-test")}</p>
                </div>
              ) : files.length > 0 ? (
                <table className="wp-list-table widefat fixed striped">
                  <thead>
                    <tr>
                      <th>{__("Name", "wpmudev-plugin-test")}</th>
                      <th>{__("Type", "wpmudev-plugin-test")}</th>
                      <th>{__("Size", "wpmudev-plugin-test")}</th>
                      <th>{__("Modified", "wpmudev-plugin-test")}</th>
                      <th>{__("Actions", "wpmudev-plugin-test")}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {files.map((file) => (
                      <tr key={file.id}>
                        <td>
                          <strong>{file.name}</strong>
                        </td>
                        <td>
                          {isFolder(file.mimeType)
                            ? __("Folder", "wpmudev-plugin-test")
                            : __("File", "wpmudev-plugin-test")}
                        </td>
                        <td>
                          {isFolder(file.mimeType)
                            ? "—"
                            : formatFileSize(file.size)}
                        </td>
                        <td>
                          {file.modifiedTime
                            ? new Date(file.modifiedTime).toLocaleDateString()
                            : __("Unknown", "wpmudev-plugin-test")}
                        </td>
                        <td className="file-actions">
                          {!isFolder(file.mimeType) && (
                            <Button
                              variant="secondary"
                              size="small"
                              onClick={() => handleDownload(file.id, file.name)}
                            >
                              {__("Download", "wpmudev-plugin-test")}
                            </Button>
                          )}
                          {file.webViewLink && (
                            <a
                              href={file.webViewLink}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="button button-small"
                            >
                              {__("View in Drive", "wpmudev-plugin-test")}
                            </a>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              ) : (
                <div className="sui-box-settings-row">
                  <p>
                    {__(
                      "No files found in your Drive. Upload a file or create a folder to get started.",
                      "wpmudev-plugin-test"
                    )}
                  </p>
                </div>
              )}
            </div>
          </div>
        </>
      )}
    </>
  );
};

if (createRoot) {
  createRoot(domElement).render(
    <StrictMode>
      <WPMUDEV_DriveTest />
    </StrictMode>
  );
} else {
  render(
    <StrictMode>
      <WPMUDEV_DriveTest />
    </StrictMode>,
    domElement
  );
}
