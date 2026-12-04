@push('footer')
  <script>
    const __fmApp = Vue.createApp({
      created() {},
      mounted() {
        try { this.showFolders = localStorage.getItem('media_show_folders') === '1'; } catch (e) {}

        this.getStorageConfig();

        this.loadMediaStats();

        // 源解析先于首次加载（panel#24）：记忆 > 语境 > 兜底 files——解析后 loadFolders
        // 一次取对树+列表（旧版语境选中排在 loadFolders 之后且只翻标签不重载，
        // 标签已是扩展源、列表还是 files 数据的错态）
        this.resolveSource();
        this.loadFolders();
      },
      data() {
        return {
          files: [],
          selectedFiles: [],
          currentFolder: null,
          rootName: "{{ __('panel/media.root_directory') }}",
          folders: [],
          foldersKey: 0,
          showFolders: false,
          folderCache: {},
          defaultProps: {
            children: 'children',
            label: 'name',
            isLeaf(data) {
              return data.hasChildren === false;
            }
          },
          folderDialog: {
            visible: false,
            form: {
              name: '',
              parent_id: ''
            }
          },
          pagination: {
            page: 1,
            per_page: 18,
            total: 0
          },
          loading: false,
          previewImageUrl: '',
          mediaStats: {
            total_files: 0,
            total_size: 0,
            size_readable: '—',
            by_disk: {},
            by_mime: [],
            loaded: false,
          },
          mediaDetail: {
            visible: false,
            loading: false,
            saving: false,
            data: null,
            altDraft: '',
          },
          // 扩展详情通用 KV 抽屉（cmspacks/panel#28）：驱动 detail 能力返回
          // {title, rows:[{label, value}]}，核心只渲染不解释语义
          extDetail: {
            visible: false,
            loading: false,
            title: '',
            rows: [],
          },
          uploadDialog: {
            visible: false
          },
          uploadUrl: '/api/panel/media/upload',
          uploadHeaders: {
            'Authorization': 'Bearer ' + document.querySelector('meta[name="api-token"]').getAttribute('content')
          },
          uploadData: {
            path: '/',
            type: 'images'
          },
          cropperOptions: {
            viewMode: 1,
            autoCropArea: 1,
            zoomable: true,
            cropBoxResizable: true,
            cropBoxMovable: true,
            dragMode: 'move',
            guides: true,
            center: true,
            highlight: false,
            background: true,
            modal: true
          },
          defaultExpandedKeys: [], // unused - kept for compatibility
          renameDialog: {
            visible: false,
            form: {
              newName: '',
              extension: '',
              file: null
            }
          },
          moveDialog: {
            visible: false,
            targetPath: null
          },
          sortField: 'created',
          sortOrder: 'desc',
          contextMenu: {
            visible: false,
            style: {
              top: '0px',
              left: '0px'
            },
            file: null
          },
          copyDialog: {
            visible: false,
            targetPath: null
          },
          isMultiSelectMode: false,
          folderContextMenu: {
            visible: false,
            style: {
              top: '0px',
              left: '0px'
            },
            folder: null
          },
          folderRenameDialog: {
            visible: false,
            form: {
              newName: '',
              folder: null
            }
          },
          folderMoveDialog: {
            visible: false,
            targetPath: null,
            folder: null
          },
          isDragging: false,
          videoDialog: {
            visible: false,
            url: ''
          },
          isIframeMode: {{ json_encode($isIframe) }},
          fileType: '{{ $type }}',
          storageConfigDialog: {
            visible: false,
            driver: 'local',
            currentDriver: 'local',
          },
          // 扩展驱动（cmspacks/panel#3）：核心不认识任何厂商，list/upload/normalize 全委托
          // window.mediaExtraDrivers[key]（驱动 JS 自行注册）；缺省 activeSource 恒为 files
          extraDrivers: window.mediaConfig.extraDrivers || [],
          activeSource: 'files',
          storageOptions: [
            {
              value: 'local',
              label: "{{ __('panel/media.local_storage') }}",
              desc: "{{ __('panel/media.local_storage_desc') }}",
              icon: 'Monitor',
            },
            {
              value: 'oss',
              label: "{{ __('panel/media.alibaba_oss') }}",
              desc: "{{ __('panel/media.alibaba_oss_desc') }}",
              icon: 'Cloudy',
            },
            {
              value: 'cos',
              label: "{{ __('panel/media.tencent_cos') }}",
              desc: "{{ __('panel/media.tencent_cos_desc') }}",
              icon: 'Upload',
            },
            {
              value: 'qiniu',
              label: "{{ __('panel/media.qiniu') }}",
              desc: "{{ __('panel/media.qiniu_desc') }}",
              icon: 'TrendCharts',
            },
            {
              value: 's3',
              label: "{{ __('panel/media.aws_s3') }}",
              desc: "{{ __('panel/media.aws_s3_desc') }}",
              icon: 'Coordinate',
            },
            {
              value: 'obs',
              label: "{{ __('panel/setting.storage_driver_obs') }}",
              desc: 'Huawei Cloud OBS',
              icon: 'OfficeBuilding',
            },
            {
              value: 'r2',
              label: "{{ __('panel/setting.storage_driver_r2') }}",
              desc: 'Cloudflare R2',
              icon: 'Promotion',
            },
            {
              value: 'minio',
              label: "{{ __('panel/setting.storage_driver_minio') }}",
              desc: 'MinIO',
              icon: 'Box',
            },
          ].filter(function(opt) {
            var enabled = window.mediaConfig.enabledDrivers || ['local'];
            return enabled.indexOf(opt.value) !== -1;
          }),
        }
      },
      computed: {
        breadcrumbItems() {
          const items = [{ name: this.rootName, path: '/' }];
          const path = this.currentFolder ? this.currentFolder.path : '/';
          if (!path || path === '/') return items;
          const segments = path.split('/').filter(Boolean);
          let cur = '';
          for (const seg of segments) {
            cur += '/' + seg;
            items.push({ name: seg, path: cur });
          }
          return items;
        },
        // 扩展驱动态左树隐藏 → 文件列表占满整行（cmspacks/panel#3；
        // panel#12 树能力驱动激活时左树显示 → 列宽与 files 态一致）
        listColSpans() {
          return this.activeSource === 'files' || this.activeTreeHandler
            ? { xs: 16, sm: 18, md: 19, lg: 20, xl: 21 }
            : { xs: 24, sm: 24, md: 24, lg: 24, xl: 24 };
        },
        // 树能力判定（cmspacks/panel#12）：驱动句柄含 tree 函数才开左树/新建文件夹，
        // 目录语境（树数据/懒加载/创建/列表过滤/上传归类）全部委托驱动句柄，
        // 核心保持厂商无关——无树能力句柄维持平铺形态。
        activeTreeHandler() {
          if (this.activeSource === 'files') return null;
          const handler = (window.mediaExtraDrivers || {})[this.activeSource] || null;
          return handler && typeof handler.tree === 'function' ? handler : null;
        },
        // 删除能力判定（cmspacks/panel#20）：驱动句柄含 delete 函数才放开右键删除入口。
        // 菜单 v-if 与删除委托必须同一来源（本 computed）——防「菜单出现但点击落旧路径」：
        // 旧路径走核心本地文件端点，对扩展驱动资产是无源删除（假成功 + 同名本地文件误删隐患）。
        // files 态恒 null（activeExtraDriver 对 files 返回 null），菜单靠「files ||」前半句直通。
        activeDeleteHandler() {
          const handler = this.activeExtraDriver();
          return handler && typeof handler.delete === 'function' ? handler : null;
        },
        // 详情能力判定（cmspacks/panel#28）：驱动句柄含 detail(file, hooks) 函数才放开
        // 「详情」菜单项；核心开通用 KV 抽屉渲染驱动返回的 {title, rows}，语义归驱动。
        activeDetailHandler() {
          const handler = this.activeExtraDriver();
          return handler && typeof handler.detail === 'function' ? handler : null;
        },
        // 文件重命名能力判定（cmspacks/panel#28）：驱动句柄含 rename(file, hooks) 函数
        // 才放开「重命名」；弹窗与端点整单归驱动（与 #20 删除同一先例）。
        activeRenameHandler() {
          const handler = this.activeExtraDriver();
          return handler && typeof handler.rename === 'function' ? handler : null;
        },
        // 目录管理能力判定（cmspacks/panel#28）：目录语境本就来自 handler.tree（#12），
        // 目录管理能力判定挂同一树能力句柄——声明 renameFolder/deleteFolder 才放开
        // 对应右键菜单项；菜单与委托同一来源，防「菜单出现但点击落旧路径」中间态。
        activeFolderRenameHandler() {
          const treeHandler = this.activeTreeHandler;
          return treeHandler && typeof treeHandler.renameFolder === 'function' ? treeHandler : null;
        },
        activeFolderDeleteHandler() {
          const treeHandler = this.activeTreeHandler;
          return treeHandler && typeof treeHandler.deleteFolder === 'function' ? treeHandler : null;
        },
        // 当前存储位置标签（cmspacks/panel#14）：#9 撤 tab 后唯一常驻来源指示。
        // files 态按 currentDriver 查 storageOptions 取驱动名；扩展态按 activeSource
        // 查 extraDrivers 取注册名；查无结果回落原始值不空白——标签全部来自数据，
        // 核心不硬编码任何厂商名。files 态切换走整页 reload（挂载重拉自动跟变），
        // 扩展态 activeSource 响应式跟变。
        activeSourceLabel() {
          if (this.activeSource === 'files') {
            const current = this.storageConfigDialog.currentDriver || 'local';
            const option = this.storageOptions.find(item => item.value === current);
            return option ? option.label : current;
          }
          const driver = (this.extraDrivers || []).find(item => item.key === this.activeSource);
          return driver ? driver.label : this.activeSource;
        },
      },
      // 弹窗打开时预选当前源卡片（cmspacks/panel#24）：files 态回填全局驱动名、
      // 扩展态回填 driver: 前缀——只在打开瞬间同步，弹窗内不反向联动。
      watch: {
        'storageConfigDialog.visible'(visible) {
          if (visible) {
            this.syncStorageDialogDriver();
          }
        },
      },
      methods: {
        refreshAll() {
          this.refreshFolders();
          this.loadFiles();
        },
        // ===== 扩展驱动委托（cmspacks/panel#3）：核心只做接缝，厂商语义全在驱动 JS =====
        activeExtraDriver() {
          if (this.activeSource === 'files') return null;
          return (window.mediaExtraDrivers || {})[this.activeSource] || null;
        },
        // ===== 存储源记忆（cmspacks/panel#24）：优先级 = 记忆 > 语境 > 兜底 files =====
        // 记忆键按媒体类型分键（video/image/all 互不踩）；回写只认弹窗显式确认
        //（rememberSource 只在 saveStorageConfig 两分支被调），自动解析永不回写，
        // 避免语境自动选中自我强化成永久记忆。
        sourceMemoryKey() {
          return 'media_last_source_' + (this.fileType || 'all');
        },
        readStoredSource() {
          try { return localStorage.getItem(this.sourceMemoryKey()); } catch (e) { return null; }
        },
        // 记忆合法性三重校验：mediaConfig 已声明 + 句柄已加载 +（选择器语境）
        // contexts 命中当前类型。files 恒合法（显式回 files 压过语境默认）；
        // type=all 独立页放宽为已注册即可；校验失败静默回落 files 且不清记忆——
        // 驱动重新启用后记忆应能恢复。
        isSourceRestorable(key) {
          if (key === 'files') return true;
          const declared = (this.extraDrivers || []).find(d => d.key === key);
          if (!declared) return false;
          if (!(window.mediaExtraDrivers || {})[key]) return false;
          if (this.fileType === 'all') return true;
          return Array.isArray(declared.contexts) && declared.contexts.includes(this.fileType);
        },
        // 源解析（挂在首次 loadFolders 之前）：先记忆、再语境（panel#6 契约——
        // 声明 contexts 且命中当前 fileType、句柄已注册 → 自动选中）、最后兜底
        // files（activeSource 初值，image 等无声明语境永不被视频源劫持）。
        resolveSource() {
          const wanted = this.readStoredSource();
          if (wanted === 'files') { this.activeSource = 'files'; return; }
          if (wanted && this.isSourceRestorable(wanted)) { this.activeSource = wanted; return; }
          const contextual = (this.extraDrivers || []).find(
            d => Array.isArray(d.contexts) && d.contexts.includes(this.fileType)
          );
          if (contextual && (window.mediaExtraDrivers || {})[contextual.key]) {
            this.activeSource = contextual.key;
          }
        },
        // 弹窗打开预选当前源卡片：扩展态带 driver: 前缀命名空间（与文件系统
        // 驱动裸值隔离），files 态用全局驱动名——旧版恒 local，扩展态高亮错位。
        syncStorageDialogDriver() {
          this.storageConfigDialog.driver = this.activeSource === 'files'
            ? (this.storageConfigDialog.currentDriver || 'local')
            : 'driver:' + this.activeSource;
        },
        // 记忆回写唯一入口：只允许显式确认路径调用（saveStorageConfig 两分支）。
        rememberSource(key) {
          try { localStorage.setItem(this.sourceMemoryKey(), key); } catch (e) {}
        },
        // 扩展驱动句柄获取（带响亮失败守卫）：驱动 tab 已选中但脚本没注册句柄
        // （部署缺件/加载失败/浏览器缓存旧页）→ 明确报错并返回 null，
        // 绝不允许调用方静默回落 files 数据源——回落会把 COS 文件冒充成
        // 扩展驱动资产，上传也跟着传错存储（prod 实锤过一次）
        requireExtraDriver() {
          const handler = this.activeExtraDriver();
          if (!handler) {
            this.$message.error('{{ __("panel/media.driver_script_missing") }}');
          }
          return handler;
        },
        normalizeFile(file) {
          const handler = this.activeExtraDriver();
          if (handler && handler.normalize) return handler.normalize(file);
          return file;
        },
        toggleShowFolders() {
          this.showFolders = !this.showFolders;
          try { localStorage.setItem('media_show_folders', this.showFolders ? '1' : '0'); } catch (e) {}
          this.pagination.page = 1;
          this.loadFiles();
        },
        updateUploadPath() {
          this.uploadData.path = this.currentFolder ? this.currentFolder.path : '/';
        },
        onUploadDialogOpen() {
          this.updateUploadPath();
        },
        uploadFile() {
          // 守卫只在扩展源调用：files 态句柄恒 null，无条件调用会对纯文件用户误报红 toast
          const handler = this.activeSource !== 'files' ? this.requireExtraDriver() : null;
          if (this.activeSource !== 'files' && !handler) {
            // 驱动脚本未加载：requireExtraDriver 已报错，这里终止，禁止走核心上传弹窗（会把文件传进当前存储）
            return;
          }
          if (handler && handler.upload) {
            // 扩展驱动态：驱动自行处理选文件/签名/直传/进度，核心只给反馈 hooks
            handler.upload({
              folder: this.currentFolder ? this.currentFolder.path : '/',
              done: () => {
                this.$message.success('{{ __("panel/media.upload_success") }}');
                this.loadFiles();
              },
              fail: (err) => {
                this.$message.error((err && err.message) || '{{ __("panel/media.upload_failed") }}');
              },
            });
            return;
          }
          this.updateUploadPath();
          this.uploadDialog.visible = true;
        },
        createFolder() {
          this.folderDialog.form.parent_id = this.currentFolder ? this.currentFolder.path : '/';
          this.folderDialog.visible = true;
        },
        createFolderUnder(node) {
          this.hideFolderContextMenu();
          this.folderDialog.form.parent_id = node && node.path
            ? node.path
            : (this.currentFolder ? this.currentFolder.path : '/');
          this.folderDialog.visible = true;
        },
        submitCreateFolder() {
          if (!this.folderDialog.form.name) {
            this.$message.warning("{{ __('panel/media.prompt_enter_folder_name') }}");
            return;
          }

          const target = this.folderDialog.form.parent_id || (this.currentFolder ? this.currentFolder.path : '/');

          // 树能力驱动（cmspacks/panel#12）：新建文件夹委托 handler.createFolder，核心不碰 media/directories
          const treeHandler = this.activeTreeHandler;
          if (treeHandler) {
            Promise.resolve(treeHandler.createFolder({
              parent_id: target,
              name: this.folderDialog.form.name,
            })).then(() => {
              this.$message.success("{{ __('panel/media.create_success') }}");
              this.folderDialog.visible = false;
              this.folderDialog.form.name = '';
              // 对齐 files 源「建完进目录+重展开」体验：记住目标语境 → loadFolders
              // 恢复到目标并刷新列表 → 逐级展开树链路，新建子目录立即可见
              // （只 loadFolders 会收起回顶层，新目录藏在父级里像「消失了」）
              this.saveCurrentPath(target);
              this.loadFolders();
              this.$nextTick(() => this.expandTreeHandlerPath(target));
            }).catch(err => {
              this.$message.error((err && err.message) || "{{ __('panel/media.create_fail') }}");
            });
            return;
          }

          http.post('media/directories', {
            name: this.folderDialog.form.name,
            parent_id: target
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.create_success') }}");
              this.folderDialog.visible = false;
              this.folderDialog.form.name = '';
              // Navigate into the target so the new subfolder shows up in both
              // the tree and the right pane. refreshFolders() clears the cache,
              // invalidates the target path and re-expands to it.
              const node = this.findNode(this.folders, target);
              this.currentFolder = node || {
                id: target,
                name: target === '/' ? this.rootName : target.split('/').filter(Boolean).pop(),
                path: target,
              };
              this.pagination.page = 1;
              this.loadFiles(target);
              this.updateUploadPath();
              this.saveCurrentPath(target);
              this.refreshFolders();
            } else {
              this.$message.error(res.message || "{{ __('panel/media.create_fail') }}");
            }
          }).catch(err => {
            this.$message.error("{{ __('panel/media.create_fail_prefix') }}" + err.message);
          });
        },
        deleteFiles() {
          if (!this.selectedFiles.length) return;

          this.$confirm("{{ __('panel/media.confirm_delete_selected_files') }}", "{{ __('panel/media.prompt') }}", {
            confirmButtonText: "{{ __('panel/media.ok') }}",
            cancelButtonText: "{{ __('panel/media.cancel') }}",
            type: 'warning'
          }).then(() => {
            const currentPath = this.currentFolder ? this.currentFolder.path : '/';
            const fileNames = this.selectedFiles.map(fileId => {
              const file = this.files.find(f => f.id === fileId);
              return file ? file.name : null;
            }).filter(name => name !== null);

            http.delete('media/files', {
              data: {
                path: currentPath,
                files: fileNames
              }
            }).then(res => {
              if (res.success) {
                this.$message.success('{{ __("panel/media.delete_success") }}');
                this.selectedFiles = [];
                this.loadFiles(currentPath);
              }
            });
          });
        },
        moveFiles() {
          if (!this.selectedFiles.length) return;
          this.moveDialog.visible = true;
        },
        copyFiles() {
          if (!this.selectedFiles.length) return;
          this.copyDialog.visible = true;
        },
        handleFileClick(event, file) {
          if (this.isDragging) return;

          if (this.isIframeMode && !file.is_dir) {
            if (window.mediaConfig.multiple) {
              this.toggleFileSelect(file);
            } else {
              window.parent.mediaCallback(this.normalizeFile(file));
              parent.layer.closeAll();
            }
          } else {
            const fileId = file.id || file.path;
            const index = this.selectedFiles.indexOf(fileId);

            if (file.is_dir) {
              if (index === -1) {
                this.selectedFiles = [fileId];
              } else {
                this.selectedFiles = [];
              }
            } else {
              if (index !== -1) {
                this.selectedFiles.splice(index, 1);
              } else {
                this.selectedFiles.push(fileId);
              }
            }
          }
        },
        handleNodeClick(data) {
          this.currentFolder = data;
          this.loadFiles(data.path);
          this.updateUploadPath();
          this.saveCurrentPath(data.path);
        },
        navigateToBreadcrumb(path) {
          if (!path) return;
          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          if (path === currentPath) return;
          const node = this.findNode(this.folders, path);
          this.currentFolder = node || {
            id: path,
            name: path.split('/').filter(Boolean).pop() || this.rootName,
            path: path,
          };
          this.pagination.page = 1;
          this.loadFiles(path);
          this.updateUploadPath();
          this.saveCurrentPath(path);
          this.$nextTick(() => this.expandToPath(path));
        },
        loadFiles(path = null) {
          this.loading = true;
          const currentPath = path !== null ? path : (this.currentFolder ? this.currentFolder.path : '/');

          // 守卫只在扩展源调用：files 态句柄恒 null，无条件调用会对纯文件用户误报红 toast（本地实锤）
          const handler = this.activeSource !== 'files' ? this.requireExtraDriver() : null;
          if (handler && handler.list) {
            // 扩展驱动态：数据源归驱动（核心 getFiles 扫文件系统列不出外部资产）
            Promise.resolve(handler.list({
              page: this.pagination.page,
              per_page: this.pagination.per_page,
              type: this.fileType,
              folder: currentPath
            }))
              .then(res => {
                this.files = (res.items || []).map(file => ({
                  ...file,
                  id: file.id || file.file_id || file.path,
                  selected: false,
                  preview_url: file.preview_url || file.url,
                  url: file.url,
                  origin_url: file.origin_url
                }));
                this.pagination.total = res.total || 0;
              })
              .catch(err => {
                this.$message.error((err && err.message) || 'Error');
              })
              .finally(() => {
                this.loading = false;
              });
            return;
          }

          if (this.activeSource !== 'files') {
            // 驱动脚本未加载：清空列表响亮失败，绝不回落 files 数据源（会把 COS 文件冒充成驱动资产）
            this.files = [];
            this.pagination.total = 0;
            this.loading = false;
            return;
          }

          const params = {
            page: this.pagination.page,
            per_page: this.pagination.per_page,
            base_folder: currentPath,
            include_directories: this.showFolders ? 1 : 0,
            sort: this.sortField,
            order: this.sortOrder,
            type: this.fileType
          };

          http.get('media/files', {
              params
            })
            .then(res => {
              this.files = res.items.map(file => ({
                ...file,
                id: file.id || file.path,
                selected: false,
                preview_url: file.url,
                url: file.url,
                origin_url: file.origin_url
              }));

              this.pagination.total = res.total;
              this.pagination.page = res.page;
            })
            .catch(err => {
              this.$message.error(err.message);
            })
            .finally(() => {
              this.loading = false;
            });
        },

        handleCurrentChange(page) {
          this.pagination.page = page;
          this.loadFiles();
        },

        handleSizeChange(size) {
          this.pagination.per_page = size;
          this.pagination.page = 1;
          this.loadFiles();
        },

        uploadFileToServer(file, path, type) {
          if (!path) {
            this.$message.error('{{ __("panel/media.upload_path_empty") }}');
            return Promise.reject(new Error('{{ __("panel/media.upload_path_empty") }}'));
          }

          const formData = new FormData();
          formData.append('file', file);
          formData.append('path', path);
          formData.append('type', type);
          
          return http.post('media/upload', formData)
            .then(res => {
              if (res.success) {
                this.$message.success('{{ __("panel/media.upload_success") }}');
                this.uploadDialog.visible = false;
                this.pagination.page = 1;
                this.loadFiles();
              } else {
                this.$message.error(res.message || '{{ __("panel/media.upload_failed") }}');
              }
            })
            .catch(err => {
              this.$message.error(err.message);
            });
        },

        beforeUpload(file) {
          if (!this.uploadData.path) {
            this.$message.error('{{ __("panel/media.upload_path_reset") }}');
            return false;
          }

          const isImage = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(file.type);
          const isVideo = ['video/mp4', 'video/webm', 'video/ogg'].includes(file.type)
          const isDoc = ['application/pdf', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation'
          ].includes(file.type)
          if (!isImage && !isVideo && !isDoc) {
            this.$message.error('{{ __("panel/media.image_video_only") }}');
            return false;
          }

          function iniSizeToBytes(size) {
            if (!size || size === 'unknown') return 0;
            
            const unit = size.slice(-1).toUpperCase();
            const value = parseInt(size.slice(0, -1));
            
            switch (unit) {
              case 'K':
                return value * 1024;
              case 'M':
                return value * 1024 * 1024;
              case 'G':
                return value * 1024 * 1024 * 1024;
              default:
                return parseInt(size);
            }
          }
          
          // Get server upload limits
          const uploadMaxFileSizeBytes = iniSizeToBytes(window.mediaConfig.uploadMaxFileSize);
          const postMaxSizeBytes = iniSizeToBytes(window.mediaConfig.postMaxSize);

          const serverMaxSizeBytes = Math.min(uploadMaxFileSizeBytes, postMaxSizeBytes);

          if (serverMaxSizeBytes > 0 && file.size > serverMaxSizeBytes) {
            const maxSizeMB = (serverMaxSizeBytes / 1024 / 1024).toFixed(2);
            this.$message.error(`{{ __("panel/media.file_too_large") }} ${maxSizeMB}MB!`);
            return false;
          }
          if (isVideo || isDoc) {
            const type = isVideo ? 'videos' : 'application';
            this.uploadFileToServer(file, this.uploadData.path, type);
            return false;
          } else {
            if (window.mediaConfig.enableCrop) {
              this.cropImage(file);
            } else {
              this.uploadFileToServer(file, this.uploadData.path, 'images');
            }
            return false;
          }
        },

        cropImage(file) {
          const reader = new FileReader();
          reader.onload = (e) => {
            const mask = document.createElement('div');
            mask.className = 'cropper-mask';
            document.body.appendChild(mask);

            // Create crop dialog
            const dialog = document.createElement('div');
            dialog.className = 'cropper-dialog';
            dialog.innerHTML = `
          <div class="cropper-container">
            <img src="${e.target.result}">
          </div>
          <div class="cropper-controls">
            <button class="el-button el-button--default el-button--small cancel-btn">{{ __("panel/media.cancel_btn") }}</button>
            <button class="el-button el-button--primary el-button--small confirm-btn">{{ __("panel/media.ok_btn") }}</button>
          </div>
        `;

            document.body.appendChild(dialog);

            const image = dialog.querySelector('img');
            const cropper = new Cropper(image, this.cropperOptions);

            dialog.querySelector('.confirm-btn').onclick = () => {
              const canvas = cropper.getCroppedCanvas({
                width: 800,
                height: 800
              });

              // Determine output format based on original file type
              const mimeType = file.type && file.type !== 'image/gif' ? file.type : 'image/png';
              const ext = mimeType === 'image/jpeg' ? '.jpg' : (mimeType === 'image/webp' ? '.webp' : '.png');
              const baseName = file.name.replace(/\.[^.]+$/, '');
              const outputName = baseName + '_cropped' + ext;

              canvas.toBlob((blob) => {
                // Wrap blob in a File to preserve filename and MIME type
                const croppedFile = new File([blob], outputName, { type: mimeType });
                this.uploadFileToServer(croppedFile, this.uploadData.path, 'images')
                  .then(() => {
                    this.pagination.page = 1;
                    this.loadFiles();
                  })
                  .finally(() => {
                    this.cleanupDialog(dialog, mask);
                    this.uploadDialog.visible = false;
                  });
              });
            };

            dialog.querySelector('.cancel-btn').onclick = () => {
              this.cleanupDialog(dialog, mask);
            };
          };
          reader.readAsDataURL(file);
        },

        handleUploadSuccess(response, file, fileList) {
          if (response.success) {
            this.$message.success('{{ __("panel/media.upload_success") }}');
            this.pagination.page = 1;
            this.loadFiles();
          } else {
            this.$message.error(response.message || '{{ __("panel/media.upload_failed") }}');
          }

          if (fileList.every(file => file.status === 'success' || file.status === 'error')) {
            this.uploadDialog.visible = false;
          }
        },

        handleUploadError(err, file) {
          this.$message.error(err.message || '{{ __("panel/media.upload_failed") }}');
        },

        handleUploadProgress(event, file) {

        },

        cleanupDialog(dialog, mask) {
          if (dialog && dialog.parentNode) {
            dialog.parentNode.removeChild(dialog);
          }
          if (mask && mask.parentNode) {
            mask.parentNode.removeChild(mask);
          }
        },

        // Save current path to localStorage——语境 key 按源隔离：files 怀文件存储
        // 驱动名（local/COS/OSS 各自的树互不相干），扩展源怀注册 key（媒体扩展
        // 驱动的目录语境不与文件存储共用，互不覆盖）。
        saveCurrentPath(path) {
          try { localStorage.setItem('media_last_path_' + (this.activeSource === 'files' ? '{{ system_setting("media_driver", "local") }}' : this.activeSource), path || '/'); } catch(e) {}
        },

        // Get last saved path
        getSavedPath() {
          try { return localStorage.getItem('media_last_path_' + (this.activeSource === 'files' ? '{{ system_setting("media_driver", "local") }}' : this.activeSource)) || '/'; } catch(e) { return '/'; }
        },

        // Recursively find node by path
        findNode(nodes, path) {
          for (const n of nodes) {
            if (n.path === path) return n;
            if (n.children) {
              const found = this.findNode(n.children, path);
              if (found) return found;
            }
          }
          return null;
        },

        // Build ancestor key list for tree expansion
        ancestorKeys(path) {
          const keys = ['/'];
          let cur = '';
          for (const seg of path.split('/').filter(Boolean)) {
            cur += '/' + seg;
            keys.push(cur);
          }
          return keys;
        },

        // Init folder tree: lazy load top-level and restore last path
        loadFolders() {
          const savedPath = this.getSavedPath();
          this.currentFolder = { id: savedPath, name: savedPath === '/' ? '/' : savedPath.split('/').filter(Boolean).pop(), path: savedPath };

          // 树能力驱动（cmspacks/panel#12）：全量树由 handler.tree 提供，核心不碰 media/folders
          const treeHandler = this.activeTreeHandler;
          if (treeHandler) {
            Promise.resolve(treeHandler.tree({ type: this.fileType }))
              .then(res => {
                this.folders = Array.isArray(res) ? res : ((res && res.items) || []);
                this.loadFiles(savedPath);
                // 恢复上次目录语境：逐级展开到 savedPath（与新建目录后的展开复用
                // 同一实现）——否则树收起在顶层，藏在父级里的子目录「看不见」
                if (savedPath && savedPath !== '/') {
                  this.$nextTick(() => this.expandTreeHandlerPath(savedPath));
                }
              })
              .catch(err => {
                this.$message.error((err && err.message) || 'Error');
                this.loadFiles(savedPath);
              });
            this.updateUploadPath();
            return;
          }

          this.loadFiles(savedPath);
          this.updateUploadPath();

          // Set root node as the initial tree data so user can click it to go back to root
          this.folders = [{
            id: '/',
            name: '{{ __("panel/media.root_directory") }}',
            path: '/',
            isRoot: true,
            hasChildren: true,
          }];

          // Restore last expanded/selected folder
          if (savedPath && savedPath !== '/') {
            this.$nextTick(() => this.expandToPath(savedPath));
          } else {
            // At root, expand root node to show first-level directories
            this.$nextTick(() => this.expandToPath('/'));
          }
        },

        // 树能力驱动专用：新建目录后逐级展开到目标路径（lazy 树展开即触发
        // loadTreeNode 委托驱动取子级）。节点 id 由驱动自定（files=路径、扩展驱动=
        // 自有 id），核心不猜 key——展开父级后从已实例化的 childNodes 按
        // data.path 找下一级；与 files 源 expandToPath（fetchDirectories 预取）平行。
        async expandTreeHandlerPath(targetPath) {
          const tree = this.$refs.folderTree;
          if (!tree || !this.activeTreeHandler || !targetPath || targetPath === '/') return;
          const segments = targetPath.split('/').filter(Boolean);
          if (!segments.length) return;

          let parent = tree.getNode('/');
          if (!parent) return;
          if (!parent.expanded && typeof parent.expand === 'function') parent.expand();

          let accumulated = '';
          for (let i = 0; i < segments.length - 1; i++) {
            accumulated += '/' + segments[i];
            const node = await this.waitForTreeChild(parent, accumulated);
            if (!node) return;
            if (!node.expanded && typeof node.expand === 'function') node.expand();
            parent = node;
          }

          const created = await this.waitForTreeChild(parent, targetPath);
          if (created && created.data && typeof tree.setCurrentKey === 'function') {
            tree.setCurrentKey(created.data.id);
          }
        },

        // 轮询等待父级下指定 path 的子节点实例化（lazy 展开异步 load，8s 上限防死等）
        waitForTreeChild(parentNode, path) {
          const started = Date.now();
          return new Promise(resolve => {
            const probe = () => {
              const child = ((parentNode && parentNode.childNodes) || []).find(n => n.data && n.data.path === path);
              if (child) return resolve(child);
              if (Date.now() - started > 8000) return resolve(null);
              setTimeout(probe, 100);
            };
            probe();
          });
        },

        // Expand tree to target path: pre-fetch in parallel, then expand level by level
        async expandToPath(targetPath) {
          const tree = this.$refs.folderTree;
          if (!tree) return;

          // Root only: re-fetch root children directly and patch the tree via
          // updateKeyChildren. The old code skipped expand() when the root was
          // already expanded, which meant refreshFolders()'s `loaded = false`
          // never triggered a reload — leaving newly created root-level
          // folders invisible until manual refresh.
          if (targetPath === '/') {
            const node = tree.getNode('/');
            if (!node) return;

            // force=true bypasses cache so newly created root-level folders
            // show up immediately.
            const items = await this.fetchDirectories('/', true);
            tree.updateKeyChildren('/', items);
            node.loaded = true;

            if (!node.expanded && typeof node.expand === 'function') {
              node.expand();
            }
            tree.setCurrentKey('/');
            return;
          }

          const hasSlash = targetPath.startsWith('/');
          const segments = targetPath.replace(/^\//, '').split('/').filter(Boolean);
          if (!segments.length) return;

          const keys = ['/'];
          let cur = '';
          for (const seg of segments) {
            cur += (cur ? '/' : '') + seg;
            keys.push(hasSlash ? '/' + cur : cur);
          }

          // 1. Pre-fetch all directory levels in parallel
          const allPaths = ['/'];
          let c = '';
          for (const seg of segments) {
            c += (c ? '/' : '') + seg;
            allPaths.push(hasSlash ? '/' + c : c);
          }

          await Promise.all(allPaths.map(p => this.fetchDirectories(p)));

          // 2. Expand level by level (cached data, instant resolve)
          let step = 0;
          const startTime = Date.now();

          const tryExpand = () => {
            if (step >= keys.length) {
              tree.setCurrentKey(keys[keys.length - 1]);
              return;
            }
            if (Date.now() - startTime > 8000) return;

            const node = tree.getNode(keys[step]);
            if (!node) {
              setTimeout(tryExpand, 100);
              return;
            }

            if (!node.expanded || !node.loaded) {
              if (typeof node.expand === 'function') {
                node.expand();
              } else {
                node.expanded = true;
              }
            }

            if (node.loaded) {
              step++;
              tryExpand();
            } else {
              setTimeout(tryExpand, 100);
            }
          };

          setTimeout(tryExpand, 100);
        },

        // Refresh tree after directory change.
        // NOTE: do NOT bump foldersKey here. Destroying and rebuilding the
        // el-tree is async, and expanding in $nextTick raced the rebuild,
        // leaving the tree blank after create/rename/move/delete. Instead we
        // keep the component mounted, invalidate already-loaded nodes along
        // the current path so the lazy loader re-fetches them (picking up the
        // new/renamed/deleted subfolder), then expand + highlight the path.
        refreshFolders() {
          this.folderCache = {};
          const target = this.currentFolder ? this.currentFolder.path : '/';
          this.$nextTick(() => {
            const tree = this.$refs.folderTree;
            if (!tree) return;
            const segs = (target || '/').replace(/^\//, '').split('/').filter(Boolean);
            const keys = ['/'];
            let cur = '';
            for (const s of segs) { cur += '/' + s; keys.push(cur); }
            keys.forEach(k => {
              const n = tree.getNode(k);
              if (n && n.loaded) n.loaded = false;
            });
            this.expandToPath(target || '/');
          });
        },

        // Map one API directory item to the el-tree node shape.
        mapDirItem(item) {
          return {
            id: item.id || item.path,
            name: item.name,
            path: item.path,
            hasChildren: item.hasChildren || false,
          };
        },

        // The directories API returns either a flat folder array (subpath),
        // or a single wrapper {isRoot: true, children: [...]} at '/'. This
        // normalizes both shapes to a flat array of tree-node items.
        normalizeDirResponse(path, raw) {
          const arr = Array.isArray(raw) ? raw : [];
          if ((path === '/' || path === '') && arr.length > 0 && arr[0].isRoot) {
            return (arr[0].children || []).map(i => this.mapDirItem(i));
          }
          return arr.map(i => this.mapDirItem(i));
        },

        // Fetch directories for a path, caching the result. Pass force=true
        // to bypass the cache (used after create/rename/move/delete).
        async fetchDirectories(path, force = false) {
          path = path || '/';
          if (!force && this.folderCache[path]) {
            return this.folderCache[path];
          }
          try {
            const res = await http.get('media/directories', { params: { base_folder: path } });
            const items = this.normalizeDirResponse(path, res.data);
            this.folderCache[path] = items;
            return items;
          } catch (e) {
            this.folderCache[path] = [];
            return [];
          }
        },

        // Shared lazy loader for main tree and dialog trees (cached)
        loadTreeNode(node, resolve) {
          // Virtual root call (no real data) — root node is in folders data, skip
          if (!node.data || !node.data.id) {
            resolve([]);
            return;
          }
          // 树能力驱动（cmspacks/panel#12）：懒加载委托 handler.tree({parent})
          const treeHandler = this.activeTreeHandler;
          if (treeHandler) {
            Promise.resolve(treeHandler.tree({ parent: node.data.path || '/', type: this.fileType }))
              .then(res => resolve(Array.isArray(res) ? res : ((res && res.items) || [])))
              .catch(() => resolve([]));
            return;
          }
          const path = node.data.path || '/';
          this.fetchDirectories(path).then(items => resolve(items));
        },

        renameFile() {
          const file = this.contextMenu.file;
          // 扩展源重命名委托（cmspacks/panel#28）：能力句柄存在才到这（菜单 v-if 同源
          // activeRenameHandler），弹窗与端点整单归驱动——核心不弹通用输入框、不走
          // media/rename 本地端点；done 后由核心刷新列表。
          if (this.activeSource !== 'files') {
            const handler = this.activeRenameHandler;
            if (!handler) return;
            this.hideContextMenu();
            handler.rename(file, {
              done: () => { this.loadFiles(); },
              fail: () => {},
            });
            return;
          }
          this.renameDialog.form.file = file;
          const extension = file.name.split('.').pop();
          const nameWithoutExt = file.name.slice(0, -(extension.length + 1));
          this.renameDialog.form.newName = nameWithoutExt;
          this.renameDialog.form.extension = extension;
          this.renameDialog.visible = true;
          this.hideContextMenu();
        },

        renameSelectedFile() {
          if (this.selectedFiles.length !== 1) return;

          const selectedFile = this.files.find(file => file.id === this.selectedFiles[0]);
          if (selectedFile) {
            this.renameDialog.form.file = selectedFile;
            const extension = selectedFile.name.split('.').pop();
            const nameWithoutExt = selectedFile.name.slice(0, -(extension.length + 1));
            this.renameDialog.form.newName = nameWithoutExt;
            this.renameDialog.form.extension = extension;
            this.renameDialog.visible = true;
          }
        },

        submitRename() {
          if (!this.renameDialog.form.newName) {
            this.$message.warning("{{ __('panel/media.enter_new_name') }}");
            return;
          }

          const file = this.renameDialog.form.file;
          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          const newFullName = `${this.renameDialog.form.newName}.${this.renameDialog.form.extension}`;

          http.post('media/rename', {
            origin_name: currentPath + '/' + file.name,
            new_name: newFullName
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.rename_success') }}");
              this.renameDialog.visible = false;
              this.loadFiles(currentPath);
            }
          });
        },

        deleteFile() {
          const file = this.contextMenu.file;
          // 扩展源删除委托（cmspacks/panel#20）：能力句柄存在才到这（菜单 v-if 同源
          // 判定 activeDeleteHandler），确认弹窗与端点调用整单归驱动——核心不弹通用
          // 确认、不走 media/files 本地端点（旧版无守卫：扩展源删除打到本地端点，
          // 对不存在文件无条件成功 → 假「删除成功」，还有同名本地文件误删隐患）
          if (this.activeSource !== 'files') {
            const handler = this.activeDeleteHandler;
            if (!handler) return;
            this.hideContextMenu();
            handler.delete([file], {
              done: () => { this.selectedFiles = []; this.loadFiles(); },
              fail: () => {},
            });
            return;
          }
          this.$confirm("{{ __('panel/media.delete_file_confirm') }}", "{{ __('panel/media.prompt') }}", {
            confirmButtonText: "{{ __('panel/media.ok') }}",
            cancelButtonText: "{{ __('panel/media.cancel') }}",
            type: 'warning'
          }).then(() => {
            const currentPath = this.currentFolder ? this.currentFolder.path : '/';
            http.delete('media/files', {
              data: {
                path: currentPath,
                files: [file.name]
              }
            }).then(res => {
              if (res.success) {
                this.$message.success("{{ __('panel/media.delete_success') }}");
                this.selectedFiles = [];
                this.loadFiles(currentPath);
              }
            });
          });
          this.hideContextMenu();
        },

        moveFile() {
          const file = this.contextMenu.file;
          this.selectedFiles = [file.id || file.path];
          this.moveDialog.visible = true;
          this.hideContextMenu();
        },

        handleMoveTargetSelect(data) {
          this.moveDialog.targetPath = data.path;
        },

        submitMove() {
          if (!this.moveDialog.targetPath) {
            this.$message.warning("{{ __('panel/media.select_target_folder') }}");
            return;
          }

          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          const files = this.selectedFiles.map(fileId => {
            const file = this.files.find(f => f.id === fileId);
            return currentPath + '/' + file.name;
          });

          http.post('media/move_files', {
            files: files,
            dest_path: this.moveDialog.targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.move_success') }}");
              this.moveDialog.visible = false;
              this.selectedFiles = [];
              this.loadFiles(currentPath);
            }
          });
        },

        showContextMenu(event, file) {
          event.preventDefault();
          // Reset first so Vue re-renders the menu for the newly clicked file.
          this.contextMenu.visible = false;
          this.contextMenu.file = null;

          // Right-click selects only the clicked file
          this.selectedFiles = [file.id || file.path];

          this.$nextTick(() => {
            this.contextMenu.file = file;
            this.contextMenu.style.top = event.clientY + 'px';
            this.contextMenu.style.left = event.clientX + 'px';
            this.contextMenu.visible = true;
          });

          // Hide menu on outside click
          document.addEventListener('click', this.hideContextMenu);
        },

        hideContextMenu() {
          this.contextMenu.visible = false;
          this.contextMenu.file = null;
          document.removeEventListener('click', this.hideContextMenu);
        },

        copyFile() {
          const file = this.contextMenu.file;
          this.selectedFiles = [file.id || file.path];
          this.copyDialog.visible = true;
          this.hideContextMenu();
        },

        copyFiles() {
          if (!this.selectedFiles.length) return;
          this.copyDialog.visible = true;
        },

        submitCopy() {
          if (!this.copyDialog.targetPath) {
            this.$message.warning("{{ __('panel/media.select_target_folder') }}");
            return;
          }

          // Get full paths of selected files
          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          const files = this.selectedFiles.map(fileId => {
            const file = this.files.find(f => f.id === fileId);
            return currentPath + '/' + file.name;
          });

          http.post('media/copy_files', {
            files: files,
            dest_path: this.copyDialog.targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.copy_success') }}");
              this.copyDialog.visible = false;
              this.selectedFiles = [];
              this.loadFiles(currentPath);
            }
          });
        },

        handleCopyTargetSelect(data) {
          this.copyDialog.targetPath = data.path;
        },

        // Toggle multi-select mode
        toggleMultiSelectMode() {
          this.isMultiSelectMode = !this.isMultiSelectMode;
          if (!this.isMultiSelectMode) {
            // Clear selection when exiting multi-select
            this.selectedFiles = [];
          }
        },

        toggleFileSelect(file) {
          const fileId = file.id || file.path;
          const index = this.selectedFiles.indexOf(fileId);
          if (index === -1) {
            this.selectedFiles.push(fileId);
          } else {
            this.selectedFiles.splice(index, 1);
          }
        },

        selectAll() {
          if (this.selectedFiles.length === this.files.length) {
            // Deselect all
            this.selectedFiles = [];
          } else {
            // Select all
            this.selectedFiles = this.files.map(file => file.id || file.path);
          }
        },

        // Show folder context menu
        showFolderContextMenu(event, data, node) {
          if (this.activeSource !== 'files') {
            // 树能力驱动态（cmspacks/panel#28）：目录右键按能力收口——句柄声明
            // renameFolder/deleteFolder 之一才出现菜单（#12 无声明维持不出现）；
            // 菜单项各自再按能力 v-if 收口。#12 旧守卫是整菜单禁用，本票起放开给
            // 声明了能力的驱动。函数判定（属性存在但非函数不算）。
            const treeHandler = this.activeTreeHandler;
            const canManage = treeHandler
              && (typeof treeHandler.renameFolder === 'function'
                || typeof treeHandler.deleteFolder === 'function');
            if (!canManage) {
              return;
            }
          }
          if (data.isRoot) return; // Root node has no context menu

          event.preventDefault();
          this.folderContextMenu.visible = true;
          this.folderContextMenu.style.top = event.clientY + 'px';
          this.folderContextMenu.style.left = event.clientX + 'px';
          this.folderContextMenu.folder = data;

          // Hide menu on outside click
          document.addEventListener('click', this.hideFolderContextMenu);
        },

        hideFolderContextMenu() {
          this.folderContextMenu.visible = false;
          document.removeEventListener('click', this.hideFolderContextMenu);
        },

        renameFolder() {
          const folder = this.folderContextMenu.folder;
          this.folderRenameDialog.form.folder = folder;
          this.folderRenameDialog.form.newName = folder.name;
          this.folderRenameDialog.visible = true;
          this.hideFolderContextMenu();
        },

        submitFolderRename() {
          if (!this.folderRenameDialog.form.newName) {
            this.$message.warning("{{ __('panel/media.enter_new_name') }}");
            return;
          }

          const folder = this.folderRenameDialog.form.folder;
          // 目录重命名委托（cmspacks/panel#28）：输入弹窗仍归核心（与 files 源同一
          // 体验），端点与报错归驱动句柄——renameFolder({node, name, done, fail})，
          // 扩展分支先于本地 media/rename return。
          if (this.activeSource !== 'files') {
            const treeHandler = this.activeFolderRenameHandler;
            if (!treeHandler) return;
            Promise.resolve(treeHandler.renameFolder({
              node: folder,
              name: this.folderRenameDialog.form.newName,
              done: () => {
                this.$message.success("{{ __('panel/media.rename_success') }}");
                this.folderRenameDialog.visible = false;
                this.refreshFolders();
              },
              fail: () => {},
            }));
            return;
          }
          http.post('media/rename', {
            origin_name: folder.path,
            new_name: this.folderRenameDialog.form.newName
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.rename_success') }}");
              this.folderRenameDialog.visible = false;
              this.refreshFolders();
            }
          });
        },

        deleteFolder() {
          const folder = this.folderContextMenu.folder;
          // 目录删除委托（cmspacks/panel#28）：扩展态整单归驱动句柄（确认弹窗+端点，
          // 与 #20 文件删除同一先例）；done 后核心收尾——当前视角在被删目录内则
          // 回退父级，并刷新树与列表。
          if (this.activeSource !== 'files') {
            const treeHandler = this.activeFolderDeleteHandler;
            if (!treeHandler) return;
            this.hideFolderContextMenu();
            Promise.resolve(treeHandler.deleteFolder({
              node: folder,
              done: () => {
                this.$message.success("{{ __('panel/media.delete_success') }}");
                const cur = this.currentFolder ? this.currentFolder.path : '/';
                const deleted = folder.path;
                if (cur === deleted || cur.startsWith(deleted + '/')) {
                  const parent = deleted.lastIndexOf('/') > 0
                    ? deleted.substring(0, deleted.lastIndexOf('/'))
                    : '/';
                  this.currentFolder = {
                    id: parent,
                    name: parent === '/' ? this.rootName : parent.split('/').filter(Boolean).pop(),
                    path: parent,
                  };
                  this.saveCurrentPath(parent);
                  this.loadFiles(parent);
                }
                this.refreshFolders();
              },
              fail: () => {},
            }));
            return;
          }
          this.$confirm("{{ __('panel/media.delete_folder_confirm') }}", "{{ __('panel/media.prompt') }}", {
            confirmButtonText: "{{ __('panel/media.ok') }}",
            cancelButtonText: "{{ __('panel/media.cancel') }}",
            type: 'warning'
          }).then(() => {
            http.delete('media/directories', {
              data: {
                name: folder.path
              }
            }).then(res => {
              if (res.success) {
                this.$message.success("{{ __('panel/media.delete_success') }}");

                // If the current view sits inside the deleted folder, fall back
                // to its parent so the path/bar/right pane stay valid.
                const cur = this.currentFolder ? this.currentFolder.path : '/';
                const deleted = folder.path;
                if (cur === deleted || cur.startsWith(deleted + '/')) {
                  const parent = deleted.lastIndexOf('/') > 0
                    ? deleted.substring(0, deleted.lastIndexOf('/'))
                    : '/';
                  this.currentFolder = {
                    id: parent,
                    name: parent === '/' ? this.rootName : parent.split('/').filter(Boolean).pop(),
                    path: parent,
                  };
                  this.loadFiles(parent);
                  this.saveCurrentPath(parent);
                } else {
                  this.loadFiles();
                }

                this.refreshFolders();
              }
            });
          });
          this.hideFolderContextMenu();
        },

        moveFolder() {
          const folder = this.folderContextMenu.folder;
          this.folderMoveDialog.folder = folder;
          this.folderMoveDialog.visible = true;
          this.hideFolderContextMenu();
        },

        handleFolderMoveTargetSelect(data) {
          // Cannot move into self or child folder
          if (data.path === this.folderMoveDialog.folder.path ||
            data.path.startsWith(this.folderMoveDialog.folder.path + '/')) {
            this.$message.warning("{{ __('panel/media.cannot_move_to_self') }}");
            return;
          }
          this.folderMoveDialog.targetPath = data.path;
        },

        submitFolderMove() {
          if (!this.folderMoveDialog.targetPath) {
            this.$message.warning("{{ __('panel/media.select_target_folder') }}");
            return;
          }

          const folder = this.folderMoveDialog.folder;
          http.post('media/move_directories', {
            source_path: folder.path,
            dest_path: this.folderMoveDialog.targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success("{{ __('panel/media.move_success') }}");
              this.folderMoveDialog.visible = false;
              this.refreshFolders();
            }
          });
        },

        // Handle file double-click
        handleFileDoubleClick(file) {
          if (file.is_dir) {
            // Enter subfolder
            const currentPath = this.currentFolder ? this.currentFolder.path : '/';
            const targetPath = currentPath === '/' ?
              '/' + file.name :
              currentPath + '/' + file.name;

            this.currentFolder = {
              id: targetPath,
              name: file.name,
              path: targetPath
            };

            if (!this.defaultExpandedKeys.includes(targetPath)) {
              this.defaultExpandedKeys.push(targetPath);
            }

            this.loadFiles(targetPath);
            this.saveCurrentPath(targetPath);

            this.$nextTick(() => {
              const treeComponent = this.$refs.folderTree;
              if (treeComponent) {
                treeComponent.setCurrentKey(targetPath);
              }
            });
          } else {

            this.confirmSelection();
          }
        },

        handleDragEnd(evt) {
          const draggedFile = this.files[evt.oldIndex];
          const targetFolder = evt.to.dataset.path;

          if (targetFolder && draggedFile) {
            this.moveFilesToFolder([draggedFile], targetFolder);
          }
        },

        moveFilesToFolder(files, targetPath) {
          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          const fileNames = files.map(file => currentPath + '/' + file.name);

          http.post('media/move_files', {
            files: fileNames,
            dest_path: targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success('{{ __("panel/media.moved_success") }}');
              this.loadFiles(currentPath);
            }
          });
        },

        handleNodeDrop(draggingNode, dropNode, type) {
          if (type !== 'inner') return;

          const sourcePath = draggingNode.data.path;
          const targetPath = dropNode.data.path;

          const sourceDir = this.getParentPath(sourcePath);
          if (sourcePath === targetPath || sourceDir === targetPath) {
            // Skip if same folder
            return;
          }

          http.post('media/move_directories', {
            source_path: sourcePath,
            dest_path: targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success('{{ __("panel/media.moved_success") }}');
              this.refreshFolders();
              if (this.currentFolder && this.currentFolder.path === sourcePath) {
                this.loadFiles(targetPath);
              }
            }
          }).catch(err => {
            this.refreshFolders();
            this.$message.error(err.message || "{{ __('panel/media.move_fail') }}");
          });
        },

        handleAllowDrop(draggingNode, dropNode, type) {
          // Safety check
          if (!draggingNode || !dropNode) return false;

          if (!draggingNode.data) {
            return type === 'inner';
          }

          if (dropNode.data.isRoot) {
            return type === 'inner';
          }
          if (draggingNode.data.path === dropNode.data.path) return false;
          if (dropNode.data.path.startsWith(draggingNode.data.path + '/')) return false;
          return type === 'inner';
        },

        handleAllowDrag(node) {
          // Root node is not draggable
          return !node.data.isRoot;
        },

        handleNodeDragEnd(draggingNode, dropNode) {
          // Clean up drag styles after DOM update
          this.$nextTick(() => {
            document.querySelectorAll('.el-tree-node').forEach(node => {
              node.classList.remove('is-dragging', 'is-drop-inner');
            });
          });

          // Refresh if drop failed
          if (!dropNode) {
            this.refreshFolders();
          }
        },

        handleDragStart(node) {
          if (node && node.$el) {
            node.$el.classList.add('is-dragging');
          }
        },

        handleDragEnter(draggingNode, dropNode) {
          // Safety check
          if (!dropNode || !dropNode.$el) return;

          if (this.handleAllowDrop(draggingNode, dropNode, 'inner')) {
            // Clear drag styles from other nodes
            document.querySelectorAll('.el-tree-node').forEach(node => {
              node.classList.remove('is-drop-inner');
            });
            // Add drag style to current node
            dropNode.$el.classList.add('is-drop-inner');
          }
        },

        handleDragLeave(draggingNode, dropNode) {
          // Safety check
          if (!dropNode || !dropNode.$el) return;

          dropNode.$el.classList.remove('is-drop-inner');
        },

        handleFileDragStart(event, file) {
          this.isDragging = true;
          this.draggedFile = file;
          event.dataTransfer.effectAllowed = 'move';
          event.target.classList.add('dragging');
        },

        handleFileDrag(event) {
        },

        handleFileDragEnd(event) {
          this.isDragging = false;
          this.draggedFile = null;
          event.target.classList.remove('dragging');
          document.querySelectorAll('.file-card').forEach(card => {
            card.classList.remove('drag-over');
          });
        },
        handleConfirm() {
          this.confirmSelection();
        },
        // Handle drag enter on tree node
        handleTreeDragEnter(event, node, data) {
          if (!this.isDragging || !this.draggedFile) return;

          if (this.draggedFile.is_dir) {
            const draggedPath = this.currentFolder.path + '/' + this.draggedFile.name;

            // Skip if dropping into self or parent
            if (draggedPath === data.path || data.path.startsWith(draggedPath + '/')) {
              return;
            }

            // Skip if current folder
            if (data.path === this.currentFolder.path) {
              return;
            }
          }

          // Clear all highlight styles
          document.querySelectorAll('.el-tree-node').forEach(node => {
            node.classList.remove('is-drop-target');
          });
          this.$refs.folderTree.$el.classList.remove('is-drop-target');

          if (data.isRoot) {
            // Highlight entire tree container for root
            this.$refs.folderTree.$el.classList.add('is-drop-target');
          } else {
            const treeNode = event.target.closest('.el-tree-node');
            if (treeNode) {
              treeNode.classList.add('is-drop-target');
            }
          }
        },

        handleTreeDragLeave(event, node) {
          // Check if mouse truly left the target element
          const relatedTarget = event.relatedTarget;
          const currentTarget = event.currentTarget;

          if (!currentTarget.contains(relatedTarget)) {
            const treeNode = event.target.closest('.el-tree-node');
            if (treeNode) {
              treeNode.classList.remove('is-drop-target');
            }
            // Remove root highlight
            this.$refs.folderTree.$el.classList.remove('is-drop-target');
          }
        },

        // Handle drop on tree node
        handleTreeDrop(event, node, data) {
          // Clear all highlight styles
          document.querySelectorAll('.el-tree-node').forEach(node => {
            node.classList.remove('is-drop-target');
          });
          this.$refs.folderTree.$el.classList.remove('is-drop-target');

          // File dropped from right panel
          if (this.isDragging && this.draggedFile) {
            const currentPath = this.currentFolder ? this.currentFolder.path : '/';
            const targetPath = data.path;

            // Skip if same folder
            if (currentPath === targetPath) {
              this.isDragging = false;
              this.draggedFile = null;
              return;
            }

            // Skip if dragging folder into itself or child
            if (this.draggedFile.is_dir) {
              const draggedPath = currentPath + '/' + this.draggedFile.name;

              // Skip if self or parent
              if (draggedPath === targetPath || targetPath.startsWith(draggedPath + '/')) {
                this.isDragging = false;
                this.draggedFile = null;
                return;
              }
            }

            const files = [currentPath + '/' + this.draggedFile.name];

            http.post('media/move_files', {
              files: files,
              dest_path: targetPath
            }).then(res => {
              if (res.success) {
                this.$message.success('{{ __("panel/media.moved_success") }}');
                this.loadFiles(currentPath);
              }
            }).catch(err => {
              this.$message.error(err.message || '{{ __("panel/media.move_fail") }}');
            }).finally(() => {
              this.isDragging = false;
              this.draggedFile = null;
            });
            return;
          }

          // Tree internal drag-and-drop
          if (node && data) {
            const sourcePath = node.data.path;
            const targetPath = data.path;

            const sourceDir = this.getParentPath(sourcePath);
            if (sourcePath === targetPath || sourceDir === targetPath) {
              return;
            }

            http.post('media/move_directories', {
              source_path: sourcePath,
              dest_path: targetPath
            }).then(res => {
              if (res.success) {
                this.$message.success('{{ __("panel/media.moved_success") }}');
                this.refreshFolders();
                if (this.currentFolder && this.currentFolder.path === sourcePath) {
                  this.loadFiles(targetPath);
                }
              }
            }).catch(err => {
              this.refreshFolders();
              this.$message.error(err.message || '{{ __("panel/media.move_fail") }}');
            });
          }
        },

        // Handle file drag enter on target
        handleFileDragEnter(event, file) {
          // Skip if not a folder or is self
          if (!this.isDragging || !this.draggedFile || !file.is_dir ||
            this.draggedFile.id === file.id ||
            this.draggedFile.path === file.path) {
            return;
          }

          const card = event.target.closest('.file-card');
          if (card) {
            // Clear other folder styles
            document.querySelectorAll('.file-card').forEach(c => {
              c.classList.remove('drag-over');
            });
            // Add drag-over style
            card.classList.add('drag-over');
          }
        },

        handleFileDragLeave(event) {
          const card = event.target.closest('.file-card');
          if (card) {
            card.classList.remove('drag-over');
          }
        },

        // Handle file drop
        handleFileDrop(event, targetFile) {
          event.preventDefault();

          // Skip if not dragging or not a folder or self
          if (!this.isDragging || !this.draggedFile || !targetFile.is_dir ||
            this.draggedFile.id === targetFile.id ||
            this.draggedFile.path === targetFile.path) {
            this.isDragging = false;
            this.draggedFile = null;
            document.querySelectorAll('.file-card').forEach(card => {
              card.classList.remove('drag-over');
            });
            return;
          }

          const currentPath = this.currentFolder ? this.currentFolder.path : '/';
          const targetPath = currentPath === '/' ?
            '/' + targetFile.name :
            currentPath + '/' + targetFile.name;

          // Skip if dropping in same folder
          const draggedFilePath = this.draggedFile.path;
          const draggedFileDir = draggedFilePath.substring(0, draggedFilePath.lastIndexOf('/')) || '/';

          if (draggedFileDir === targetPath) {
            this.isDragging = false;
            this.draggedFile = null;
            document.querySelectorAll('.file-card').forEach(card => {
              card.classList.remove('drag-over');
            });
            return;
          }

          const files = [currentPath + '/' + this.draggedFile.name];

          http.post('media/move_files', {
            files: files,
            dest_path: targetPath
          }).then(res => {
            if (res.success) {
              this.$message.success('{{ __("panel/media.moved_success") }}');
              this.loadFiles(currentPath);
            }
          }).catch(err => {
            this.$message.error(err.message || '{{ __("panel/media.move_fail") }}');
          }).finally(() => {
            this.isDragging = false;
            this.draggedFile = null;
            document.querySelectorAll('.file-card').forEach(card => {
              card.classList.remove('drag-over');
            });
          });
        },
        getParentPath(path) {
          if (!path) return '/';
          const parts = path.split('/');
          parts.pop();
          return parts.join('/') || '/';
        },
        handleFileSelect(file) {
          if (this.isIframeMode && window.parent.mediaCallback) {
            if (!this.isMultiSelectMode) {
              window.parent.mediaCallback(this.normalizeFile(file));
              parent.layer.closeAll();
              return;
            }
            this.toggleFileSelect(file);
          }
        },
        // Confirm selection (multi-select mode)
        confirmSelection() {
          if (this.isIframeMode && window.parent.mediaCallback) {
            if (this.selectedFiles.length === 0) {
              this.$message.warning('{{ __("panel/media.select_at_least") }}');
              return;
            }
            const selectedFiles = this.files.filter(file =>
              this.selectedFiles.includes(file.id || file.path)
            );
            // 扩展驱动态：选中对象先过 normalize（扩展字段原样透传给 picker 回调）
            const pickedFiles = selectedFiles.map(file => this.normalizeFile(file));
            if (window.mediaConfig.multiple) {
              window.parent.mediaCallback(pickedFiles);
            } else {
              window.parent.mediaCallback(pickedFiles[0]);
            }
            parent.layer.closeAll();
          }
        },
        saveStorageConfig() {
          // panel#9：弹窗里两类卡片在此分流——
          // 扩展驱动卡片带 'driver:' 前缀命名空间（与文件系统驱动裸值隔离）：
          // 只切媒体库数据源并重载列表后 return，绝不落到 http.post——
          // media/storage_config 写的是 media_driver（全站文件存储开关，图片也走），
          // 媒体库来源切换不能碰它。
          const driver = this.storageConfigDialog.driver;
          if (driver.indexOf('driver:') === 0) {
            const key = driver.slice(7);
            this.storageConfigDialog.visible = false;
            this.activeSource = key;
            // 显式确认回写记忆（panel#24）：下次同语境打开直接落该源
            this.rememberSource(key);
            this.selectedFiles = [];
            this.pagination.page = 1;
            // 必须重载左树（loadFolders 内部已含列表刷新）：树能力驱动的树来自
            // handler.tree——只刷 loadFiles 会让左树挂着 files 源的旧目录树
            this.loadFolders();
            return;
          }
          // 文件系统驱动：切回 files 数据源再写 media_driver（页面随后整页刷新生效）
          this.activeSource = 'files';
          // 显式回 files 同样回写记忆（panel#24）：否则视频语境的语境默认
          // 会永远压住用户「回到本地」的显式选择
          this.rememberSource('files');
          http.post('media/storage_config', { driver: driver })
            .then(res => {
              if (res.success) {
                this.$message.success(res.message || "{{ __('panel/media.storage_config_saved') }}");
                this.storageConfigDialog.visible = false;
                setTimeout(() => {
                  window.location.reload();
                }, 1500);
              } else {
                this.$message.error(res.message || "{{ __('panel/media.storage_config_save_failed') }}");
              }
            })
            .catch(err => {
              this.$message.error(err.response?.data?.message || "{{ __('panel/media.storage_config_save_failed') }}");
            });
        },

        getStorageConfig() {
          http.get('media/storage_config')
            .then(res => {
              if (res.success && res.data) {
                this.storageConfigDialog.driver = res.data.driver || 'local';
                this.storageConfigDialog.currentDriver = res.data.driver || 'local';
              }
            })
            .catch(() => {
              this.storageConfigDialog.driver = 'local';
              this.storageConfigDialog.currentDriver = 'local';
            });
        },
        onSortChange() {
          this.pagination.page = 1;
          this.loadFiles();
        },

        playVideo(file) {
          this.videoDialog.url = file.origin_url || file.url;
          this.videoDialog.visible = true;
        },

        showPreview(file) {
          this.previewImageUrl = file.origin_url || file.url;
        },

        onVideoDialogClose() {
          this.videoDialog.url = '';
        },

        toggleSortField(field) {
          if (this.sortField === field) {
            this.sortOrder = this.sortOrder === 'asc' ? 'desc' : 'asc';
          } else {
            this.sortField = field;
            this.sortOrder = 'desc';
          }
          this.pagination.page = 1;
          this.loadFiles();
        },

        toggleSortOrder() {
          this.sortOrder = this.sortOrder === 'asc' ? 'desc' : 'asc';
          this.pagination.page = 1;
          this.loadFiles();
        },

        isImageFile(file) {
          if (!file || file.is_dir) return false;
          var ext = (file.name || '').split('.').pop().toLowerCase();
          return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].indexOf(ext) !== -1;
        },

        // ===== Media Library: stats & detail panel =====
        loadMediaStats() {
          http.get('media/stats')
            .then(res => {
              if (res?.success && res?.data) {
                this.mediaStats = { ...res.data, loaded: true };
              }
            })
            .catch(err => {
              // silent: stats are nice-to-have
              console.warn('loadMediaStats failed', err);
            });
        },

        // 详情入口分流（cmspacks/panel#28）：本地媒体（media_id）走既有 showMediaDetail；
        // 扩展源走 detail 能力句柄——handler.detail(file, {done, fail})，done 收到驱动给的
        // {title, rows:[{label, value}]}，核心开通用 KV 抽屉渲染，语义归驱动。
        showFileDetail(file) {
          if (file && file.media_id) {
            this.showMediaDetail(file);
            return;
          }
          const handler = this.activeDetailHandler;
          if (!handler) return;
          this.hideContextMenu();
          this.extDetail.visible = true;
          this.extDetail.loading = true;
          this.extDetail.title = '';
          this.extDetail.rows = [];
          Promise.resolve(handler.detail(file, {
            done: (data) => {
              this.extDetail.loading = false;
              this.extDetail.title = (data && data.title) || '';
              this.extDetail.rows = (data && data.rows) || [];
            },
            fail: () => {
              this.extDetail.visible = false;
              this.extDetail.loading = false;
            },
          })).catch(() => {
            this.extDetail.visible = false;
            this.extDetail.loading = false;
          });
        },

        showMediaDetail(file) {
          const mediaId = file?.media_id;
          console.log('[file manager] showMediaDetail', { mediaId, path: file?.path, name: file?.name, mediaReference: file?.media_reference });
          if (!mediaId) {
            this.$message.warning("{{ __('panel/media.media_not_found') }}");
            return;
          }
          this.mediaDetail.visible   = true;
          this.mediaDetail.loading   = true;
          this.mediaDetail.data      = null;
          this.mediaDetail.altDraft  = '';
          http.get(`media/media/${mediaId}`)
            .then(res => {
              if (res?.success && res?.data) {
                this.mediaDetail.data    = res.data;
                this.mediaDetail.altDraft = res.data?.alt || '';
              } else {
                this.$message.error(res?.message || "{{ __('panel/media.media_not_found') }}");
                this.mediaDetail.visible = false;
              }
            })
            .catch(err => {
              this.$message.error(err?.message || 'Error');
              this.mediaDetail.visible = false;
            })
            .finally(() => {
              this.mediaDetail.loading = false;
            });
        },

        saveMediaAlt() {
          if (!this.mediaDetail.data?.id) return;
          this.mediaDetail.saving = true;
          http.patch(`media/media/${this.mediaDetail.data.id}`, { alt: this.mediaDetail.altDraft })
            .then(res => {
              if (res?.success) {
                this.$message.success("{{ __('panel/media.media_updated') }}");
                if (this.mediaDetail.data) {
                  this.mediaDetail.data.alt = this.mediaDetail.altDraft || null;
                }
              } else {
                this.$message.error(res?.message || 'Error');
              }
            })
            .catch(err => {
              this.$message.error(err?.message || 'Error');
            })
            .finally(() => {
              this.mediaDetail.saving = false;
            });
        },

        formatBytesForHumans(bytes) {
          if (!bytes || bytes <= 0) return '0 B';
          const units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
          const exp = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
          return (bytes / Math.pow(1024, exp)).toFixed(1) + ' ' + units[exp];
        },
      },
      beforeUnmount() {
        document.removeEventListener('click', this.hideContextMenu);
        document.removeEventListener('click', this.hideFolderContextMenu);
      },
    });

    @if(ai_enabled())
    @include('aicore::media._ai-image-script')
    @endif

    __fmApp.use(ElementPlus, window.ElementPlusLocaleZhCn ? { locale: ElementPlusLocaleZhCn } : {});
    // Register all icons globally (official approach from Element Plus docs)
    for (const [key, component] of Object.entries(ElementPlusIconsVue)) {
      __fmApp.component(key, component);
    }
    __fmApp.mount('#app');
  </script>
@endpush
