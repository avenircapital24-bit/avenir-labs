const readFileAsText = (file) => new Promise((resolve, reject) => {
  const reader = new FileReader();

  reader.onload = () => {
    if (typeof reader.result !== 'string') {
      reject(new Error('The selected file could not be read as text.'));
      return;
    }

    resolve(reader.result);
  };
  reader.onerror = () => reject(reader.error || new Error('Failed to read the selected HTML file.'));
  reader.onabort = () => reject(new Error('Reading the selected HTML file was aborted.'));
  reader.readAsText(file);
});

export function getCurrentHtmlContent({ isRawHtmlMode, formContent, editorContent }) {
  return isRawHtmlMode ? formContent : (editorContent ?? formContent);
}

export function useHtmlFileUpload(onHtmlLoaded) {
  let latestReadId = 0;
  let pendingRead = Promise.resolve(true);

  const handleHtmlFileUpload = (event) => {
    const file = event.target?.files?.[0];
    if (!file) return;

    const readId = ++latestReadId;
    pendingRead = readFileAsText(file).then(
      (html) => {
        if (readId === latestReadId) {
          onHtmlLoaded(html);
        }

        return true;
      },
      (error) => {
        if (readId === latestReadId) {
          console.error('Failed to read the selected HTML file:', error);
          return false;
        }

        return true;
      }
    );
  };

  const waitForHtmlFileUpload = async () => {
    while (true) {
      const read = pendingRead;
      const succeeded = await read;
      if (read === pendingRead) return succeeded;
    }
  };

  return {
    handleHtmlFileUpload,
    waitForHtmlFileUpload,
  };
}
